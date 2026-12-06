<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\CloudinaryImageService;
use App\Services\MachineStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VendingMachineController extends Controller
{
    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 120) : '';
        $query = VendingMachine::withCount('stocks')->with('stocks');
        if ($search !== '') {
            $query->where(fn ($machine) => $machine->where('code', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('location', 'like', '%'.$search.'%'));
        }
        $machines = $query->orderBy('name')->paginate(12)->withQueryString();
        $default = VendigoSetting::defaultThreshold();
        $machines->getCollection()->each(fn ($machine) => $machine->low_count = $machine->lowStockCount($default));
        return view('machines.index', compact('machines', 'search'));
    }

    public function show(Request $request, VendingMachine $machine, MachineStatusService $statuses)
    {
        $machine->load(['stocks.product']);
        $settings = VendigoSetting::current();
        foreach ($statuses->describe($machine, (int) $settings->default_low_stock_threshold, (int) $settings->offline_after_hours) as $key => $value) {
            $machine->{$key} = $value;
        }
        $taskQuery = $machine->replenishments()->with('assignee');
        if ($request->user()->role === 'replenisher') {
            $taskQuery->where('assigned_to', $request->user()->id);
        }
        $recentTasks = $taskQuery->latest()->take(5)->get();
        $slotSearch = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 120) : '';
        $stocks = $machine->stocks->filter(fn ($stock) => $slotSearch === '' || str_contains(mb_strtolower($stock->product->name), mb_strtolower($slotSearch)))->values();

        return view('machines.show', compact('machine', 'recentTasks', 'stocks', 'slotSearch'));
    }

    public function create()
    {
        $products = Product::orderBy('name')->get();
        return view('machines.create', compact('products'));
    }

    public function store(Request $request, CloudinaryImageService $images)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:vending_machines,code'],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'model' => ['nullable', 'string', 'max:120'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'threshold' => ['nullable', 'integer', 'min:0'],
            'stocks' => ['nullable', 'array'],
            'stocks.*.quantity' => ['required_with:stocks', 'integer', 'min:0'],
            'stocks.*.capacity' => ['required_with:stocks', 'integer', 'min:1'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $machine = DB::transaction(function () use ($data) {
            $machine = VendingMachine::create(collect($data)->except(['stocks', 'image'])->all());
            foreach ($data['stocks'] ?? [] as $productId => $stock) {
                if (Product::whereKey($productId)->exists()) $machine->stocks()->create(['product_id' => $productId, 'quantity' => $stock['quantity'], 'capacity' => $stock['capacity']]);
            }
            return $machine;
        });

        if ($request->hasFile('image')) {
            try {
                $images->replace($machine, $request->file('image'), 'machines');
            } catch (\Throwable $exception) {
                $machine->delete();
                return back()->withInput()->withErrors(['image' => 'The image could not be uploaded. Check Cloudinary configuration and try again.']);
            }
        }

        return redirect()->route('machines.index')->with('success', 'Vending machine added.');
    }

    /** Managers can correct the address and verified navigation pin. */
    public function updateLocation(Request $request, VendingMachine $machine)
    {
        $data = $request->validate([
            'location' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);
        $machine->update($data);

        return back()->with('success', 'Machine destination updated.');
    }

    /** Managers can replace or remove a machine photo from the fleet list. */
    public function updateImage(Request $request, VendingMachine $machine, CloudinaryImageService $images)
    {
        $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
        ]);

        try {
            if ($request->hasFile('image')) {
                $images->replace($machine, $request->file('image'), 'machines');
            } elseif ($request->boolean('remove_image')) {
                $images->remove($machine);
            }
        } catch (\Throwable $exception) {
            return back()->withErrors(['image' => 'The machine image could not be changed. Check Cloudinary configuration and try again.']);
        }

        return back()->with('success', 'Machine image updated.');
    }
}

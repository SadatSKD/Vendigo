<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\MachinePlacementApplication;
use App\Notifications\PlacementUpdateNotification;
use App\Services\PlacementTransitionService;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\CloudinaryImageService;
use App\Services\MachineStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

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

    public function create(Request $request)
    {
        $application = null;
        if ($request->filled('application')) {
            abort_unless($request->user()->role === 'admin', 403);
            $application = MachinePlacementApplication::findOrFail($request->query('application'));
            abort_unless($application->status === 'installation_scheduled' && ! $application->vending_machine_id, 409);
        }
        $products = Product::orderBy('name')->get();
        return view('machines.create', compact('products', 'application'));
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
            'placement_application_id' => ['nullable', 'integer', 'exists:machine_placement_applications,id'],
        ]);
        $placementId = $data['placement_application_id'] ?? null;
        abort_if($placementId && $request->user()->role !== 'admin', 403);
        if (! $placementId) {
            // Preserve the regular manager workflow; a placement installation has extra checks below.
            $machine = DB::transaction(function () use ($data) {
                $machine = VendingMachine::create(collect($data)->except(['stocks', 'image', 'placement_application_id'])->all());
                foreach ($data['stocks'] ?? [] as $productId => $stock) {
                    if (Product::whereKey($productId)->exists()) $machine->stocks()->create(['product_id' => $productId, 'quantity' => $stock['quantity'], 'capacity' => $stock['capacity']]);
                }
                return $machine;
            });
            if ($request->hasFile('image')) {
                try {
                    $images->replace($machine, $request->file('image'), 'machines');
                } catch (Throwable $exception) {
                    $machine->delete();
                    return back()->withInput()->withErrors(['image' => 'The image could not be uploaded. Check Cloudinary configuration and try again.']);
                }
            }
            return redirect()->route('machines.index')->with('success', 'Vending machine added.');
        }
        $image = null;
        try {
            if ($request->hasFile('image')) $image = $images->upload($request->file('image'), 'machines');
        } catch (Throwable $exception) {
            report($exception);
            return back()->withInput()->withErrors(['image' => 'The image could not be uploaded. Check Cloudinary configuration and try again.']);
        }

        try {
            $machine = DB::transaction(function () use ($data, $image, $placementId, $request) {
                $application = MachinePlacementApplication::lockForUpdate()->findOrFail($placementId);
                abort_unless($application->status === 'installation_scheduled' && ! $application->vending_machine_id, 409);
                $machine = VendingMachine::create(collect($data)->except(['stocks', 'image', 'placement_application_id'])->all() + ['is_active' => false]);
                if ($image) $machine->forceFill(['image_public_id' => $image['public_id'], 'image_url' => $image['url']])->save();
                foreach ($data['stocks'] ?? [] as $productId => $stock) {
                    if (Product::whereKey($productId)->exists()) $machine->stocks()->create(['product_id' => $productId, 'quantity' => $stock['quantity'], 'capacity' => $stock['capacity']]);
                }
                app(PlacementTransitionService::class)->change($application, 'installed', $request->user(), 'The machine has been installed and is awaiting activation.', attributes: ['vending_machine_id' => $machine->id]);
                return $machine;
            });
        } catch (Throwable $exception) {
            $images->deleteQuietly($image['public_id'] ?? null);
            throw $exception;
        }
        $application = MachinePlacementApplication::with('applicant')->findOrFail($placementId);
        $application->applicant?->notify(new PlacementUpdateNotification($application, 'The machine has been installed and is awaiting activation.'));

        return redirect()->route('machines.show', $machine)->with('success', 'Machine installed. Complete the activation checks.');
    }

    public function activate(Request $request, VendingMachine $machine)
    {
        $request->validate(['activation_confirmed' => ['accepted']]);
        DB::transaction(function () use ($machine, $request) {
            $locked = VendingMachine::lockForUpdate()->findOrFail($machine->id);
            abort_if($locked->is_active, 409, 'This machine is already active.');
            $application = $locked->placementApplication()->firstOrFail();
            abort_unless($application->status === 'installed' && $locked->stocks()->exists(), 409, 'Add initial stock before activation.');
            $locked->update(['is_active' => true]);
            $application->events()->create([
                'actor_id' => $request->user()->id,
                'from_status' => 'installed', 'to_status' => 'installed',
                'public_message' => 'The vending machine is now active.',
            ]);
        });
        $machine->placementApplication?->applicant?->notify(new PlacementUpdateNotification($machine->placementApplication, 'The vending machine is now active.'));
        return back()->with('success', 'Machine activated.');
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

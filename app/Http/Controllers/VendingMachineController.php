<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VendingMachineController extends Controller
{
    public function index()
    {
        $machines = VendingMachine::withCount('stocks')->with('stocks')->orderBy('name')->paginate(12);
        $default = VendigoSetting::defaultThreshold();
        $machines->getCollection()->each(fn ($machine) => $machine->low_count = $machine->lowStockCount($default));
        return view('machines.index', compact('machines'));
    }

    public function create()
    {
        $products = Product::orderBy('name')->get();
        return view('machines.create', compact('products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:vending_machines,code'],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:120'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'threshold' => ['nullable', 'integer', 'min:0'],
            'stocks' => ['nullable', 'array'],
            'stocks.*.quantity' => ['required_with:stocks', 'integer', 'min:0'],
            'stocks.*.capacity' => ['required_with:stocks', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($data) {
            $machine = VendingMachine::create(collect($data)->except('stocks')->all());
            foreach ($data['stocks'] ?? [] as $productId => $stock) {
                if (Product::whereKey($productId)->exists()) $machine->stocks()->create(['product_id' => $productId, 'quantity' => $stock['quantity'], 'capacity' => $stock['capacity']]);
            }
        });
        return redirect()->route('machines.index')->with('success', 'Vending machine added.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LowStockAlertController extends Controller
{
    public function index(Request $request)
    {
        $query = LowStockAlert::with(['machine', 'product', 'acknowledger'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")
            ->latest('triggered_at');

        if (in_array($request->query('status'), ['active', 'acknowledged', 'resolved'], true)) {
            $query->where('status', $request->query('status'));
        }
        if (in_array($request->query('severity'), ['low', 'out_of_stock'], true)) {
            $query->where('severity', $request->query('severity'));
        }
        if ($request->filled('machine')) {
            $query->where('vending_machine_id', $request->integer('machine'));
        }
        if ($request->filled('q')) {
            $term = $request->string('q')->toString();
            $query->where(fn ($nested) => $nested
                ->whereHas('product', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orWhereHas('machine', fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')));
        }

        $alerts = $query->paginate(12)->withQueryString();

        $active = LowStockAlert::where('status', 'active');
        $counts = [
            'active' => (clone $active)->count(),
            'out' => (clone $active)->where('severity', 'out_of_stock')->count(),
            'machines' => (clone $active)->distinct()->count('vending_machine_id'),
            'resolved' => LowStockAlert::where('status', 'resolved')->count(),
        ];
        $machines = VendingMachine::orderBy('name')->get();

        $offlineAfterHours = (int) VendigoSetting::current()->offline_after_hours;
        return view('low-stock.index', compact('alerts', 'counts', 'machines', 'offlineAfterHours'));
    }

    public function show(LowStockAlert $alert)
    {
        $alert->load(['machine', 'product', 'acknowledger', 'events.actor']);
        return view('low-stock.show', compact('alert'));
    }

    public function acknowledge(Request $request, LowStockAlert $alert)
    {
        DB::transaction(function () use ($request, $alert) {
            $locked = LowStockAlert::whereKey($alert->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'active', 422, 'Only active alerts can be acknowledged.');
            $locked->update(['status' => 'acknowledged', 'acknowledged_by' => $request->user()->id, 'acknowledged_at' => now()]);
            $locked->events()->create([
                'actor_user_id' => $request->user()->id, 'action' => 'acknowledged',
                'from_status' => 'active', 'to_status' => 'acknowledged',
                'quantity' => $locked->current_quantity ?? $locked->quantity_at_trigger,
                'threshold' => $locked->current_threshold ?? $locked->threshold_at_trigger,
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Alert acknowledged.');
    }

    public function thresholds(Request $request)
    {
        $machines = VendingMachine::with(['stocks.product'])->orderBy('name')->get();
        $settings = VendigoSetting::current();

        $canEdit = $request->user()->role === 'admin';
        return view('low-stock.thresholds', compact('machines', 'settings', 'canEdit'));
    }

    public function updateThresholds(Request $request, LowStockAlertService $alerts)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'default_low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'machines' => ['nullable', 'array'],
            'machines.*.threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'stocks' => ['nullable', 'array'],
            'stocks.*.item_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        DB::transaction(function () use ($data, $alerts) {
            // Validate every posted row before writing any threshold in the batch.
            $machines = [];
            foreach ($data['machines'] ?? [] as $id => $values) {
                $machine = ctype_digit((string) $id) ? VendingMachine::whereKey($id)->first() : null;
                if (! $machine) {
                    throw ValidationException::withMessages(['machines' => 'A machine no longer exists. Refresh the settings page.']);
                }
                $machines[$id] = $machine;
            }
            $stocks = [];
            foreach ($data['stocks'] ?? [] as $id => $values) {
                $stock = ctype_digit((string) $id) ? MachineProductStock::whereKey($id)->first() : null;
                if (! $stock) {
                    throw ValidationException::withMessages(['stocks' => 'An item no longer exists. Refresh the settings page.']);
                }
                if (isset($values['item_threshold']) && $values['item_threshold'] > $stock->capacity) {
                    throw ValidationException::withMessages(['stocks.'.$id.'.item_threshold' => 'Item threshold cannot exceed its capacity.']);
                }
                $stocks[$id] = $stock;
            }
            VendigoSetting::current()->update(['default_low_stock_threshold' => $data['default_low_stock_threshold']]);
            foreach ($machines as $id => $machine) $machine->update(['threshold' => $data['machines'][$id]['threshold'] ?? null]);
            foreach ($stocks as $id => $stock) $stock->update(['item_threshold' => $data['stocks'][$id]['item_threshold'] ?? null]);
            $alerts->sync();
        });

        return redirect()->route('low-stock.thresholds')->with('success', 'Threshold settings saved.');
    }
}

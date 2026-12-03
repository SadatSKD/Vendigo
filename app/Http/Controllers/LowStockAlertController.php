<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Http\Request;

class LowStockAlertController extends Controller
{
    public function index(Request $request, LowStockAlertService $service)
    {
        $service->sync();

        $query = LowStockAlert::with(['machine', 'product'])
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

        return view('low-stock.index', compact('alerts', 'counts', 'machines'));
    }

    public function acknowledge(LowStockAlert $alert)
    {
        abort_unless($alert->status === 'active', 422, 'Only active alerts can be acknowledged.');
        $alert->update(['status' => 'acknowledged']);

        return back()->with('success', 'Alert acknowledged.');
    }

    public function thresholds()
    {
        $machines = VendingMachine::with(['stocks.product'])->orderBy('name')->get();
        $settings = VendigoSetting::current();

        return view('low-stock.thresholds', compact('machines', 'settings'));
    }

    public function updateThresholds(Request $request)
    {
        $data = $request->validate([
            'default_low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'machines' => ['nullable', 'array'],
            'machines.*.threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'stocks' => ['nullable', 'array'],
            'stocks.*.item_threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        VendigoSetting::current()->update(['default_low_stock_threshold' => $data['default_low_stock_threshold']]);
        foreach ($data['machines'] ?? [] as $id => $values) {
            VendingMachine::whereKey($id)->update(['threshold' => $values['threshold'] ?? null]);
        }
        foreach ($data['stocks'] ?? [] as $id => $values) {
            MachineProductStock::whereKey($id)->update(['item_threshold' => $values['item_threshold'] ?? null]);
        }
        app(LowStockAlertService::class)->sync();

        return redirect()->route('low-stock.thresholds')->with('success', 'Threshold settings saved.');
    }
}

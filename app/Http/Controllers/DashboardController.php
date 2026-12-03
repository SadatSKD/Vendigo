<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\Product;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;

class DashboardController extends Controller
{
    public function index(LowStockAlertService $service)
    {
        $service->sync();

        $products = Product::paginate(10);
        $machineCount = VendingMachine::where('is_active', true)->count();
        $activeAlerts = LowStockAlert::where('status', 'active')->count();
        $outOfStock = LowStockAlert::where('status', 'active')->where('severity', 'out_of_stock')->count();

        // Live low-stock alerts (worst first) shown on the dashboard.
        $alerts = LowStockAlert::with(['machine', 'product'])
            ->whereIn('status', ['active', 'acknowledged'])
            ->orderByRaw("CASE severity WHEN 'out_of_stock' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->latest('triggered_at')
            ->take(8)
            ->get();

        $default = VendigoSetting::defaultThreshold();
        $machines = VendingMachine::with('stocks')->where('is_active', true)->latest()->take(6)->get()
            ->each(function ($machine) use ($default) {
                $machine->low_count = $machine->lowStockCount($default);
                $machine->out_count = $machine->outOfStockCount();
            });

        return view('dashboard', compact('products', 'machineCount', 'activeAlerts', 'outOfStock', 'alerts', 'machines'));
    }
}

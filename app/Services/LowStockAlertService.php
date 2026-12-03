<?php

namespace App\Services;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\VendigoSetting;
use Illuminate\Support\Facades\DB;

class LowStockAlertService
{
    /**
     * Bring alert records in line with the latest machine stock.
     *
     * - an alert opens when quantity <= effective threshold (item -> machine -> merchant default)
     * - an open alert is refreshed while the stock stays low
     * - an acknowledged alert becomes active again if the item runs out completely
     * - an open alert is resolved when stock recovers, the machine is deactivated or the slot is removed
     */
    public function sync(): void
    {
        DB::transaction(function () {
            $default = VendigoSetting::defaultThreshold();

            $open = LowStockAlert::whereIn('status', ['active', 'acknowledged'])
                ->orderBy('triggered_at')
                ->get()
                ->keyBy(fn ($alert) => $alert->vending_machine_id.'-'.$alert->product_id);

            $seen = [];

            MachineProductStock::with('machine')
                ->whereHas('machine', fn ($q) => $q->where('is_active', true))
                ->get()
                ->each(function (MachineProductStock $stock) use ($default, $open, &$seen) {
                    $key = $stock->vending_machine_id.'-'.$stock->product_id;
                    $seen[$key] = true;
                    $threshold = $stock->effectiveThreshold($default);
                    $quantity = (int) $stock->quantity;
                    $severity = $quantity <= 0 ? 'out_of_stock' : 'low';
                    $alert = $open->get($key);

                    if ($quantity <= $threshold) {
                        if (!$alert) {
                            LowStockAlert::create([
                                'vending_machine_id' => $stock->vending_machine_id,
                                'product_id' => $stock->product_id,
                                'quantity_at_trigger' => $quantity,
                                'threshold_at_trigger' => $threshold,
                                'severity' => $severity,
                                'status' => 'active',
                                'triggered_at' => now(),
                            ]);
                            return;
                        }

                        $changes = ['quantity_at_trigger' => $quantity, 'threshold_at_trigger' => $threshold, 'severity' => $severity];
                        if ($severity === 'out_of_stock' && $alert->severity !== 'out_of_stock') {
                            $changes['status'] = 'active'; // worsened since it was acknowledged
                        }
                        $alert->update($changes);
                    } elseif ($alert) {
                        $alert->update(['status' => 'resolved', 'resolved_at' => now()]);
                    }
                });

            // Open alerts whose machine was deactivated or whose slot no longer exists.
            $stale = $open->reject(fn ($alert, $key) => isset($seen[$key]))->pluck('id');
            if ($stale->isNotEmpty()) {
                LowStockAlert::whereIn('id', $stale)->update(['status' => 'resolved', 'resolved_at' => now()]);
            }
        });
    }
}

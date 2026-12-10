<?php

namespace App\Services;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Support\Facades\DB;

class LowStockAlertService
{
    /** Reconcile one machine after a write, or all machines during the scheduled repair scan. */
    public function sync(?int $machineId = null): void
    {
        if ($machineId === null) {
            VendingMachine::query()->orderBy('id')->pluck('id')->each(fn ($id) => $this->sync((int) $id));
            return;
        }

        DB::transaction(function () use ($machineId) {
            // All stock writers lock the machine first. This also serializes competing scans.
            $machine = VendingMachine::whereKey($machineId)->lockForUpdate()->first();
            if (! $machine) return;
            $default = VendigoSetting::defaultThreshold();
            $open = LowStockAlert::where('vending_machine_id', $machineId)
                ->whereIn('status', ['active', 'acknowledged'])->lockForUpdate()->get();
            $stocks = $machine->is_active
                ? MachineProductStock::where('vending_machine_id', $machineId)->orderBy('id')->lockForUpdate()->get()
                : collect();
            $seen = [];

            foreach ($stocks as $stock) {
                $threshold = (int) ($stock->item_threshold ?? $machine->threshold ?? $default);
                $quantity = (int) $stock->quantity;
                $severity = $quantity === 0 ? 'out_of_stock' : 'low';
                $alert = $open->first(fn ($item) => (int) ($item->open_stock_key ?? $item->machine_product_stock_id) === $stock->id
                    || ($item->vending_machine_id === $stock->vending_machine_id && $item->product_id === $stock->product_id));

                if ($quantity > $threshold) {
                    if ($alert) {
                        $this->resolve($alert, 'stock_recovered', $quantity, $threshold);
                        $seen[$alert->id] = true;
                    }
                    continue;
                }
                if (! $alert) {
                    $alert = LowStockAlert::create([
                        'vending_machine_id' => $machineId, 'product_id' => $stock->product_id,
                        'machine_product_stock_id' => $stock->id, 'open_stock_key' => $stock->id,
                        'quantity_at_trigger' => $quantity, 'threshold_at_trigger' => $threshold,
                        'current_quantity' => $quantity, 'current_threshold' => $threshold,
                        'last_checked_at' => now(), 'severity' => $severity,
                        'status' => 'active', 'triggered_at' => now(),
                    ]);
                    $this->event($alert, 'opened', null, 'active', $quantity, $threshold);
                    continue;
                }

                $seen[$alert->id] = true;
                $worsened = $alert->severity !== 'out_of_stock' && $severity === 'out_of_stock';
                $previousStatus = $alert->status;
                $alert->update([
                    'machine_product_stock_id' => $stock->id, 'open_stock_key' => $stock->id,
                    'current_quantity' => $quantity, 'current_threshold' => $threshold,
                    'last_checked_at' => now(), 'severity' => $severity,
                    'status' => $worsened ? 'active' : $previousStatus,
                ]);
                if ($worsened) $this->event($alert, 'worsened', $previousStatus, $alert->status, $quantity, $threshold);
            }

            // Removed stock and deactivated machines no longer have an actionable low-stock item.
            foreach ($open as $alert) {
                if (! isset($seen[$alert->id])) {
                    $this->resolve($alert, $machine->is_active ? 'stock_removed' : 'machine_deactivated',
                        (int) ($alert->current_quantity ?? $alert->quantity_at_trigger),
                        (int) ($alert->current_threshold ?? $alert->threshold_at_trigger));
                }
            }
        });
        // Planning is recoverable by the scheduled scan; a failure must not reject a stock report.
        try {
            app(ReplenishmentPlanningService::class)->planForMachine($machineId);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function resolve(LowStockAlert $alert, string $reason, int $quantity, int $threshold): void
    {
        $previous = $alert->status;
        $alert->update([
            'status' => 'resolved', 'resolved_at' => now(), 'resolution_reason' => $reason,
            'open_stock_key' => null, 'current_quantity' => $quantity,
            'current_threshold' => $threshold, 'last_checked_at' => now(),
        ]);
        $this->event($alert, 'resolved', $previous, 'resolved', $quantity, $threshold, $reason);
    }

    private function event(LowStockAlert $alert, string $action, ?string $from, string $to, int $quantity, int $threshold, ?string $reason = null): void
    {
        $alert->events()->create([
            'action' => $action, 'from_status' => $from, 'to_status' => $to,
            'quantity' => $quantity, 'threshold' => $threshold, 'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}

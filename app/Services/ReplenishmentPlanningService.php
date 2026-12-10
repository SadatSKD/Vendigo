<?php

namespace App\Services;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Replenishment;
use App\Models\VendingMachine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReplenishmentPlanningService
{
    /** The scheduler and manual repair button use the same idempotent planner. */
    public function planAll(): array
    {
        $totals = ['created' => 0, 'updated' => 0, 'review' => 0, 'skipped' => 0];
        $ids = LowStockAlert::whereIn('status', ['active', 'acknowledged'])
            ->distinct()->orderBy('vending_machine_id')->pluck('vending_machine_id');
        foreach ($ids as $id) {
            $result = $this->planForMachine((int) $id);
            $totals[$result]++;
        }
        return $totals;
    }

    public function planForMachine(int $machineId): string
    {
        return DB::transaction(function () use ($machineId) {
            // Every stock writer and machine deactivation locks this row first.
            $machine = VendingMachine::whereKey($machineId)->lockForUpdate()->first();
            if (! $machine?->is_active) return 'skipped';

            $alerts = LowStockAlert::where('vending_machine_id', $machineId)
                ->whereIn('status', ['active', 'acknowledged'])->orderBy('id')->get();
            $existing = Replenishment::where('vending_machine_id', $machineId)
                ->where('status', 'pending')->lockForUpdate()->first();
            $existing?->load('items');
            if ($existing && ! $existing->needs_review) {
                foreach ($existing->items as $item) {
                    $stock = MachineProductStock::where('vending_machine_id', $machineId)
                        ->where('product_id', $item->product_id)->first();
                    if (! $stock || (int) $item->quantity_before !== (int) $stock->quantity
                        || (int) $item->suggested_quantity !== max(0, (int) $stock->capacity - (int) $stock->quantity)) {
                        $existing->update(['needs_review' => true, 'plan_version' => $existing->plan_version + 1]);
                        $this->event($existing, 'stock_changed_review', null, ['product_id' => $item->product_id]);
                        break;
                    }
                }
            }
            $eligible = [];
            foreach ($alerts as $alert) {
                // One incident is handled once, even if actual loading leaves it low.
                if (DB::table('replenishment_items')->where('low_stock_alert_id', $alert->id)->exists()) continue;
                if ($existing?->items->contains('product_id', $alert->product_id)) {
                    // An already planned product needs a source-link review, not a duplicate line.
                    if (! $existing->needs_review) {
                        $existing->update(['needs_review' => true, 'plan_version' => $existing->plan_version + 1]);
                        $this->event($existing, 'new_alert_review', null, ['alert_ids' => [$alert->id]]);
                    }
                    continue;
                }
                $stock = MachineProductStock::where('vending_machine_id', $machineId)
                    ->where('product_id', $alert->product_id)->first();
                if (! $stock || $stock->capacity <= $stock->quantity) continue;
                $eligible[] = [$alert, $stock];
            }
            if (! $eligible) return 'skipped';

            if ($existing) {
                $hasProgress = $existing->items()->whereNotNull('checked_at')->exists()
                    || $existing->items()->whereNotNull('actual_quantity_added')->exists();
                if ($existing->assigned_to || $existing->plan_edited_by || $hasProgress) {
                    if ($existing->needs_review) return 'skipped';
                    $existing->update(['needs_review' => true, 'plan_version' => $existing->plan_version + 1]);
                    $this->event($existing, 'new_alert_review', null, ['alert_ids' => array_map(fn ($row) => $row[0]->id, $eligible)]);
                    return 'review';
                }
                $task = $existing;
            } else {
                $task = Replenishment::create([
                    'reference' => 'RH-'.strtoupper(Str::random(10)),
                    'vending_machine_id' => $machineId, 'open_machine_key' => $machineId,
                    'status' => 'pending', 'planning_source' => 'automatic', 'planned_at' => now(),
                    'needs_review' => false,
                ]);
            }

            foreach ($eligible as [$alert, $stock]) {
                $suggested = max(0, (int) $stock->capacity - (int) $stock->quantity);
                $task->items()->create([
                    'product_id' => $stock->product_id, 'machine_product_stock_id' => $stock->id,
                    'low_stock_alert_id' => $alert->id, 'quantity_before' => $stock->quantity,
                    'quantity_added' => $suggested, 'quantity_after' => $stock->quantity + $suggested,
                    'suggested_quantity' => $suggested, 'planned_quantity' => $suggested,
                ]);
            }
            if ($existing) $task->update(['plan_version' => $task->plan_version + 1, 'planned_at' => now()]);
            $this->event($task, $existing ? 'auto_extended' : 'generated', null,
                ['alert_ids' => array_map(fn ($row) => $row[0]->id, $eligible)]);
            return $existing ? 'updated' : 'created';
        });
    }

    public function event(Replenishment $task, string $action, ?int $actorId, array $details = []): void
    {
        DB::table('replenishment_plan_events')->insert([
            'replenishment_id' => $task->id, 'actor_id' => $actorId,
            'action' => $action, 'details' => json_encode($details), 'created_at' => now(),
        ]);
    }

    /** Explicit retry is the only way to re-plan a still-open incident already handled once. */
    public function retry(Replenishment $source, int $actorId, string $reason): Replenishment
    {
        return DB::transaction(function () use ($source, $actorId, $reason) {
            $machine = VendingMachine::whereKey($source->vending_machine_id)->lockForUpdate()->firstOrFail();
            if (! $machine->is_active || Replenishment::where('vending_machine_id', $machine->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['reason' => 'This machine is inactive or already has an open task.']);
            }
            $alerts = LowStockAlert::where('vending_machine_id', $machine->id)
                ->whereIn('status', ['active', 'acknowledged'])->get();
            $lines = [];
            foreach ($alerts as $alert) {
                $stock = MachineProductStock::where('vending_machine_id', $machine->id)
                    ->where('product_id', $alert->product_id)->first();
                if ($stock && $stock->capacity > $stock->quantity) $lines[] = [$alert, $stock];
            }
            if (! $lines) throw ValidationException::withMessages(['reason' => 'No actionable low-stock items remain for this machine.']);
            $task = Replenishment::create([
                'reference' => 'RH-'.strtoupper(Str::random(10)),
                'vending_machine_id' => $machine->id, 'open_machine_key' => $machine->id,
                'status' => 'pending', 'planning_source' => 'retry', 'planned_at' => now(),
            ]);
            foreach ($lines as [$alert, $stock]) {
                $suggested = $stock->capacity - $stock->quantity;
                $task->items()->create([
                    'product_id' => $stock->product_id, 'machine_product_stock_id' => $stock->id,
                    'low_stock_alert_id' => $alert->id, 'quantity_before' => $stock->quantity,
                    'quantity_added' => $suggested, 'quantity_after' => $stock->capacity,
                    'suggested_quantity' => $suggested, 'planned_quantity' => $suggested,
                ]);
            }
            $this->event($task, 'retried', $actorId, ['from_task' => $source->id, 'reason' => $reason]);
            return $task;
        });
    }
}

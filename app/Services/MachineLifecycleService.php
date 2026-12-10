<?php

namespace App\Services;

use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Support\Facades\DB;

class MachineLifecycleService
{
    public function __construct(private LowStockAlertService $alerts) {}

    public function deactivate(VendingMachine $machine, User $actor, string $reason): int
    {
        $assignees = DB::transaction(function () use ($machine, $actor, $reason) {
            $locked = VendingMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->is_active, 409, 'This machine is already inactive.');
            $tasks = Replenishment::where('vending_machine_id', $locked->id)->where('status', 'pending')
                ->lockForUpdate()->get();
            $locked->update([
                'is_active' => false, 'deactivated_at' => now(),
                'deactivated_by' => $actor->id, 'deactivation_reason' => $reason,
            ]);
            $locked->lifecycleEvents()->create([
                'actor_id' => $actor->id, 'action' => 'deactivated',
                'was_active' => true, 'is_active' => false, 'reason' => $reason,
            ]);
            foreach ($tasks as $task) {
                $task->update([
                    'status' => 'cancelled', 'open_machine_key' => null, 'cancelled_at' => now(),
                    'cancelled_by' => $actor->id, 'cancellation_reason' => 'Machine deactivated: '.$reason,
                ]);
                app(ReplenishmentPlanningService::class)->event($task, 'cancelled', $actor->id,
                    ['reason' => 'Machine deactivated: '.$reason]);
            }
            $this->alerts->sync($locked->id);

            return $tasks->pluck('assigned_to')->filter()->unique()->all();
        });

        // Notifications are created after the machine and tasks are committed.
        $notified = 0;
        foreach (User::whereIn('id', $assignees)->get() as $worker) {
            try {
                $worker->notify(new \App\Notifications\MachineDeactivatedNotification($machine));
                $notified++;
            } catch (\Throwable $exception) {
                // Notification failure must not turn a committed shutdown into a misleading 500.
                report($exception);
            }
        }

        return $notified;
    }

    public function reactivate(VendingMachine $machine, User $actor, LowStockAlertService $alerts): void
    {
        DB::transaction(function () use ($machine, $actor, $alerts) {
            $locked = VendingMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            abort_unless(! $locked->is_active && $locked->deactivated_at !== null, 409, 'This machine was not deactivated.');
            abort_unless($locked->stocks()->exists() && trim($locked->location) !== '', 409, 'Check the address and initial stock first.');
            $locked->update([
                'is_active' => true, 'deactivated_at' => null,
                'deactivated_by' => null, 'deactivation_reason' => null,
            ]);
            $locked->lifecycleEvents()->create([
                'actor_id' => $actor->id, 'action' => 'reactivated',
                'was_active' => false, 'is_active' => true,
            ]);
            $alerts->sync($locked->id);
        });
    }
}

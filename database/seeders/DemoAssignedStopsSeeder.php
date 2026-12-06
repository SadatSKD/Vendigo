<?php

namespace Database\Seeders;

use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** A few real pending assignments make the field interface testable. Safe to rerun. */
class DemoAssignedStopsSeeder extends Seeder
{
    public function run(): void
    {
        $worker = User::where('role', 'replenisher')->oldest()->first();
        if (! $worker) return;

        $defaultThreshold = VendigoSetting::defaultThreshold();
        foreach (['VM-001', 'VM-DEMO-06', 'VM-DEMO-09'] as $index => $code) {
            $machine = VendingMachine::with('stocks')->where('code', $code)->first();
            if (! $machine || Replenishment::where('vending_machine_id', $machine->id)->where('status', 'pending')->exists()) continue;

            $lowStocks = $machine->stocks->filter(fn ($stock) => $stock->quantity <= ($stock->item_threshold ?? $machine->threshold ?? $defaultThreshold));
            if ($lowStocks->isEmpty()) continue;

            DB::transaction(function () use ($machine, $lowStocks, $worker, $index) {
                $task = Replenishment::firstOrCreate(['reference' => sprintf('RH-DEMO-%02d', $index + 2)], [
                    'vending_machine_id' => $machine->id,
                    'status' => 'pending',
                    'assigned_to' => $worker->id,
                    'assigned_at' => now(),
                    'service_date' => now('Asia/Dhaka')->toDateString(),
                ]);
                if (! $task->wasRecentlyCreated) return;

                foreach ($lowStocks as $stock) {
                    $add = max(0, $stock->capacity - $stock->quantity);
                    if ($add === 0) continue;
                    $task->items()->create([
                        'product_id' => $stock->product_id,
                        'quantity_before' => $stock->quantity,
                        'quantity_added' => $add,
                        'quantity_after' => $stock->quantity + $add,
                    ]);
                }
            });
        }
    }
}

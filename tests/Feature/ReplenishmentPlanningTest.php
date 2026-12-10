<?php

namespace Tests\Feature;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use App\Services\ReplenishmentPlanningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplenishmentPlanningTest extends TestCase
{
    use RefreshDatabase;

    private function machineWithLowItem(): array
    {
        $machine = VendingMachine::create(['code' => 'VM-PLAN', 'name' => 'Test stop', 'location' => 'Dhaka']);
        $product = Product::factory()->create();
        $stock = MachineProductStock::create(['vending_machine_id' => $machine->id,
            'product_id' => $product->id, 'quantity' => 2, 'capacity' => 20]);
        return [$machine, $stock];
    }

    public function test_alert_reconciliation_creates_one_plan_and_repeated_scans_do_not_duplicate_it(): void
    {
        [$machine, $stock] = $this->machineWithLowItem();
        $alerts = app(LowStockAlertService::class);
        $alerts->sync($machine->id);
        $alerts->sync($machine->id);
        $this->assertSame('skipped', app(ReplenishmentPlanningService::class)->planForMachine($machine->id));
        $this->assertSame(1, Replenishment::count());
        $task = Replenishment::first();
        $item = $task->items()->first();
        $this->assertNull($task->assigned_to);
        $this->assertSame($machine->id, (int) $task->open_machine_key);
        $this->assertSame(18, $item->suggested_quantity);
        $this->assertSame(18, $item->planned_quantity);
        $this->assertNotNull($item->low_stock_alert_id);
        $this->assertSame($stock->id, $item->machine_product_stock_id);
    }

    public function test_unassigned_plan_grows_and_assigned_plan_flags_new_item_for_review(): void
    {
        [$machine] = $this->machineWithLowItem();
        $alerts = app(LowStockAlertService::class);
        $alerts->sync($machine->id);
        $task = Replenishment::first();
        $second = Product::factory()->create();
        MachineProductStock::create(['vending_machine_id' => $machine->id,
            'product_id' => $second->id, 'quantity' => 1, 'capacity' => 10]);
        $alerts->sync($machine->id);
        $this->assertSame(2, $task->items()->count());
        $this->assertSame(2, $task->fresh()->plan_version);

        $worker = User::factory()->create(['role' => 'replenisher']);
        $task->update(['assigned_to' => $worker->id]);
        $third = Product::factory()->create();
        MachineProductStock::create(['vending_machine_id' => $machine->id,
            'product_id' => $third->id, 'quantity' => 0, 'capacity' => 12]);
        $alerts->sync($machine->id);
        $this->assertSame(2, $task->items()->count());
        $this->assertTrue($task->fresh()->needs_review);
        $this->assertSame('skipped', app(ReplenishmentPlanningService::class)->planForMachine($machine->id));
    }

    public function test_operator_can_edit_plan_without_changing_stock_and_worker_cannot(): void
    {
        [$machine, $stock] = $this->machineWithLowItem();
        app(LowStockAlertService::class)->sync($machine->id);
        $task = Replenishment::first();
        $operator = User::factory()->create(['role' => 'operator']);
        $worker = User::factory()->create(['role' => 'replenisher']);
        $url = route('replenishments.plan.update', $task);
        $payload = ['plan_version' => 1, 'items' => [$stock->id => ['quantity' => 7]]];
        $this->actingAs($worker)->get(route('replenishments.plan.edit', $task))->assertForbidden();
        $this->patch($url, $payload)->assertForbidden();
        $this->actingAs($operator)->get(route('replenishments.plan.edit', $task))->assertOk();
        $this->patch($url, ['plan_version' => 1, 'items' => [$stock->id => ['quantity' => 19]]])
            ->assertSessionHasErrors('items.'.$stock->id.'.quantity');
        $this->patch($url, $payload)->assertRedirect(route('replenishments.show', $task));
        $this->assertSame(2, $stock->fresh()->quantity);
        $this->assertSame(18, $task->items()->first()->suggested_quantity);
        $this->assertSame(7, $task->items()->first()->planned_quantity);
        $this->assertSame(2, $task->fresh()->plan_version);
        $this->patch($url, $payload)->assertSessionHasErrors('plan_version');
    }

    public function test_completed_low_incident_is_not_planned_again(): void
    {
        [$machine, $stock] = $this->machineWithLowItem();
        app(LowStockAlertService::class)->sync($machine->id);
        $task = Replenishment::first();
        $item = $task->items()->first();
        $admin = User::factory()->create(['role' => 'admin']);
        $worker = User::factory()->create(['role' => 'replenisher']);
        $this->actingAs($admin)->post(route('replenishments.complete', $task), [
            'items' => [$item->id => 1], 'duration_minutes' => 5,
        ])->assertStatus(422);
        $task->update(['assigned_to' => $worker->id]);
        $this->actingAs($admin)->post(route('replenishments.complete', $task), [
            'items' => [$item->id => 1], 'duration_minutes' => 5,
        ])->assertForbidden();
        $this->actingAs($worker)->post(route('replenishments.complete', $task), [
            'items' => [$item->id => 1], 'duration_minutes' => 5,
        ])->assertRedirect();
        $this->assertSame(3, $stock->fresh()->quantity);
        $this->assertNull($task->fresh()->open_machine_key);
        app(LowStockAlertService::class)->sync($machine->id);
        $this->assertSame(1, Replenishment::count());
    }

    public function test_cancelled_incident_stays_suppressed_until_manager_retries_with_reason(): void
    {
        [$machine] = $this->machineWithLowItem();
        app(LowStockAlertService::class)->sync($machine->id);
        $task = Replenishment::first();
        $operator = User::factory()->create(['role' => 'operator']);
        $worker = User::factory()->create(['role' => 'replenisher']);
        $this->actingAs($worker)->post(route('replenishments.cancel', $task), ['reason' => 'No stock ready'])->assertForbidden();
        $this->actingAs($operator)->post(route('replenishments.cancel', $task), ['reason' => 'No stock ready'])->assertRedirect();
        $this->assertNull($task->fresh()->open_machine_key);
        app(LowStockAlertService::class)->sync($machine->id);
        $this->assertSame(1, Replenishment::count());
        $this->post(route('replenishments.retry', $task), ['reason' => 'Ready for another visit'])->assertRedirect();
        $this->assertSame(2, Replenishment::count());
        $this->assertSame('retry', Replenishment::latest('id')->first()->planning_source);
        $this->post(route('replenishments.retry', $task), ['reason' => 'One more visit'])->assertSessionHasErrors('reason');
    }

    public function test_stock_drift_flags_plan_and_requires_new_version_before_dispatch(): void
    {
        [$machine, $stock] = $this->machineWithLowItem();
        app(LowStockAlertService::class)->sync($machine->id);
        $task = Replenishment::first();
        $stock->update(['quantity' => 3]);
        app(LowStockAlertService::class)->sync($machine->id);
        $this->assertTrue($task->fresh()->needs_review);
        $this->assertSame(2, $task->fresh()->plan_version);
        $operator = User::factory()->create(['role' => 'operator']);
        $worker = User::factory()->create(['role' => 'replenisher']);
        $this->actingAs($operator)->post(route('replenishments.assign', $task), ['assigned_to' => $worker->id])->assertStatus(422);
        $this->patch(route('replenishments.plan.update', $task), [
            'plan_version' => 1, 'items' => [$stock->id => ['quantity' => 12]],
        ])->assertSessionHasErrors('plan_version');
        $this->patch(route('replenishments.plan.update', $task), [
            'plan_version' => 2, 'items' => [$stock->id => ['quantity' => 12]],
        ])->assertRedirect();
        $this->assertFalse($task->fresh()->needs_review);
    }
}

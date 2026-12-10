<?php

namespace Tests\Feature;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReplenishmentTest extends TestCase
{
    use RefreshDatabase;

    private function lowMachine(string $code = 'VM-001', int $quantity = 2): array
    {
        $machine = VendingMachine::create(['code' => $code, 'name' => 'Machine '.$code, 'location' => 'Dhaka']);
        $product = Product::factory()->create();
        $stock = MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => $quantity, 'capacity' => 20]);

        return [$machine, $product, $stock];
    }

    public function test_generate_creates_one_pending_task_per_machine_with_suggested_quantities(): void
    {
        [$machine, , $stock] = $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('replenishments.generate'))->assertRedirect(route('replenishments.index'));
        $this->actingAs($admin)->post(route('replenishments.generate')); // second run must not duplicate

        $this->assertSame(1, Replenishment::count());
        $item = Replenishment::first()->items()->first();
        $this->assertSame(18, $item->quantity_added);
        $this->assertSame(20, $item->quantity_after);
    }

    public function test_replenisher_cannot_generate_or_assign(): void
    {
        $this->lowMachine();
        $field = User::factory()->create(['role' => 'replenisher']);

        $this->actingAs($field)->post(route('replenishments.generate'))->assertForbidden();
    }

    public function test_assign_only_accepts_field_staff(): void
    {
        $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('replenishments.generate'));
        $task = Replenishment::first();
        $field = User::factory()->create(['role' => 'replenisher']);

        $this->actingAs($field)->get(route('field.stops', ['tab' => 'all']))
            ->assertOk()->assertDontSee($task->reference);

        $this->actingAs($admin)->post(route('replenishments.assign', $task), ['assigned_to' => $admin->id])->assertSessionHasErrors('assigned_to');
        $this->actingAs($admin)->post(route('replenishments.assign', $task), ['assigned_to' => $field->id])->assertRedirect();

        $this->assertSame($field->id, $task->fresh()->assigned_to);
        $this->actingAs($field)->get(route('field.stops', ['tab' => 'all']))
            ->assertOk()->assertSee($task->reference);
    }

    public function test_assigned_replenisher_records_actual_quantities_and_stock_updates(): void
    {
        [, , $stock] = $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $field = User::factory()->create(['role' => 'replenisher']);
        $this->actingAs($admin)->post(route('replenishments.generate'));
        $task = Replenishment::first();
        $task->update(['assigned_to' => $field->id]);
        $item = $task->items()->first();

        $this->actingAs($field)->post(route('replenishments.complete', $task), [
            'items' => [$item->id => 10], 'duration_minutes' => 15, 'notes' => 'Door sticks',
        ])->assertRedirect(route('replenishments.show', $task));

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertSame($field->id, $task->completed_by);
        $this->assertSame(12, $stock->fresh()->quantity);             // 2 + the 10 actually loaded
        $this->assertSame(10, $item->fresh()->quantity_added);        // actual, not suggested
        $this->assertSame(12, $item->fresh()->quantity_after);
        $this->assertSame('resolved', LowStockAlert::first()->status); // 12 > default threshold 5
        $this->assertDatabaseHas('machine_stock_entries', [
            'replenishment_id' => $task->id, 'source' => 'replenishment',
            'quantity_before' => 2, 'quantity_after' => 12, 'delta' => 10,
        ]);
    }

    public function test_quantity_over_slot_capacity_is_rejected_without_changing_stock(): void
    {
        [, , $stock] = $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('replenishments.generate'));
        $task = Replenishment::first();
        $item = $task->items()->first();
        $worker = User::factory()->create(['role' => 'replenisher']);
        $task->update(['assigned_to' => $worker->id]);

        $this->actingAs($worker)->post(route('replenishments.complete', $task), ['items' => [$item->id => 500], 'duration_minutes' => 5])
            ->assertSessionHasErrors('items.'.$item->id);

        $this->assertSame(2, $stock->fresh()->quantity);
        $this->assertSame(18, $item->fresh()->quantity_added);
        $this->assertSame('pending', $task->fresh()->status);
    }

    public function test_other_replenisher_cannot_complete_and_completed_task_cannot_be_redone(): void
    {
        $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $mine = User::factory()->create(['role' => 'replenisher']);
        $other = User::factory()->create(['role' => 'replenisher']);
        $this->actingAs($admin)->post(route('replenishments.generate'));
        $task = Replenishment::first();
        $task->update(['assigned_to' => $mine->id]);
        $item = $task->items()->first();
        $payload = ['items' => [$item->id => 5], 'duration_minutes' => 5];

        $this->actingAs($other)->post(route('replenishments.complete', $task), $payload)->assertForbidden();
        $this->actingAs($mine)->post(route('replenishments.complete', $task), $payload)->assertRedirect();
        $this->actingAs($mine)->post(route('replenishments.complete', $task), $payload)->assertStatus(422);
        $this->assertSame(1, \App\Models\MachineStockEntry::where('replenishment_id', $task->id)->count());
    }

    public function test_history_stats_count_only_completed_units(): void
    {
        $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('replenishments.generate')); // pending, suggests 18 units

        $response = $this->actingAs($admin)->get(route('replenishments.index'));

        $response->assertOk();
        $this->assertSame(0, $response->viewData('stats')['units']);
        $this->assertSame(1, $response->viewData('stats')['pending']);
    }

    public function test_history_filters_by_machine_person_and_date_and_export_respects_them(): void
    {
        [$m1] = $this->lowMachine('VM-AAA');
        [$m2] = $this->lowMachine('VM-BBB');
        $a = User::factory()->create(['role' => 'replenisher', 'name' => 'Anna Field']);
        $b = User::factory()->create(['role' => 'replenisher', 'name' => 'Ben Field']);
        $p = Product::first();
        foreach ([[$m1, $a, '2026-11-01 10:00:00', 'RH-OLD111'], [$m2, $b, '2026-11-20 10:00:00', 'RH-NEW222']] as [$m, $u, $at, $ref]) {
            $r = Replenishment::create(['reference' => $ref, 'vending_machine_id' => $m->id, 'status' => 'completed', 'assigned_to' => $u->id, 'completed_by' => $u->id, 'completed_at' => $at, 'duration_minutes' => 10]);
            $r->items()->create(['product_id' => $p->id, 'quantity_before' => 1, 'quantity_added' => 5, 'quantity_after' => 6]);
        }
        $admin = User::factory()->create(['role' => 'admin']);

        $byMachine = $this->actingAs($admin)->get(route('replenishments.index', ['machine' => $m1->id]));
        $byMachine->assertSee('RH-OLD111')->assertDontSee('RH-NEW222');

        $byPerson = $this->actingAs($admin)->get(route('replenishments.index', ['replenisher' => $b->id]));
        $byPerson->assertSee('RH-NEW222')->assertDontSee('RH-OLD111');

        $byDate = $this->actingAs($admin)->get(route('replenishments.index', ['from' => '2026-11-15', 'to' => '2026-11-30']));
        $byDate->assertSee('RH-NEW222')->assertDontSee('RH-OLD111');

        $search = $this->actingAs($admin)->get(route('replenishments.index', ['q' => 'Anna']));
        $search->assertSee('RH-OLD111')->assertDontSee('RH-NEW222');

        $csv = $this->actingAs($admin)->get(route('replenishments.export', ['from' => '2026-11-15']))->streamedContent();
        $this->assertStringContainsString('RH-NEW222', $csv);
        $this->assertStringNotContainsString('RH-OLD111', $csv);
    }

    public function test_csv_export_neutralises_formula_injection(): void
    {
        [$machine, $product] = $this->lowMachine();
        $admin = User::factory()->create(['role' => 'admin']);
        $r = Replenishment::create(['reference' => 'RH-CSV001', 'vending_machine_id' => $machine->id, 'status' => 'completed', 'completed_by' => $admin->id, 'completed_at' => now(), 'duration_minutes' => 1, 'notes' => '=HYPERLINK("http://evil")']);
        $r->items()->create(['product_id' => $product->id, 'quantity_before' => 0, 'quantity_added' => 1, 'quantity_after' => 1]);

        $csv = $this->actingAs($admin)->get(route('replenishments.export'))->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}

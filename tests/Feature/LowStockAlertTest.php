<?php

namespace Tests\Feature;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\User;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LowStockAlertTest extends TestCase
{
    use RefreshDatabase;

    private function machine(array $attrs = []): VendingMachine
    {
        return VendingMachine::create($attrs + ['code' => 'VM-'.fake()->unique()->numerify('###'), 'name' => 'Test machine', 'location' => 'Dhaka']);
    }

    private function stock(VendingMachine $machine, int $quantity, array $attrs = []): MachineProductStock
    {
        $product = Product::factory()->create();

        return MachineProductStock::create($attrs + ['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => $quantity, 'capacity' => 20]);
    }

    public function test_alert_opens_when_quantity_reaches_the_merchant_default(): void
    {
        VendigoSetting::current()->update(['default_low_stock_threshold' => 5]);
        $machine = $this->machine();
        $this->stock($machine, 5);   // equal to threshold -> alert
        $this->stock($machine, 6);   // above -> no alert

        app(LowStockAlertService::class)->sync();

        $this->assertSame(1, LowStockAlert::count());
        $this->assertSame('low', LowStockAlert::first()->severity);
    }

    public function test_threshold_priority_is_item_then_machine_then_default(): void
    {
        VendigoSetting::current()->update(['default_low_stock_threshold' => 5]);
        $machine = $this->machine(['threshold' => 10]);
        $this->stock($machine, 8);                         // machine threshold 10 -> alert
        $this->stock($machine, 8, ['item_threshold' => 3]); // item override 3 -> no alert

        app(LowStockAlertService::class)->sync();

        $this->assertSame(1, LowStockAlert::count());
        $this->assertSame(10, LowStockAlert::first()->threshold_at_trigger);
    }

    public function test_zero_stock_is_out_of_stock_and_sync_does_not_duplicate(): void
    {
        $this->stock($this->machine(), 0);

        app(LowStockAlertService::class)->sync();
        app(LowStockAlertService::class)->sync();

        $this->assertSame(1, LowStockAlert::count());
        $this->assertSame('out_of_stock', LowStockAlert::first()->severity);
    }

    public function test_alert_resolves_when_stock_recovers(): void
    {
        $stock = $this->stock($this->machine(), 1);
        app(LowStockAlertService::class)->sync();

        $stock->update(['quantity' => 15]);
        app(LowStockAlertService::class)->sync();

        $alert = LowStockAlert::first();
        $this->assertSame('resolved', $alert->status);
        $this->assertNotNull($alert->resolved_at);
    }

    public function test_acknowledged_alert_reopens_when_item_runs_out(): void
    {
        $stock = $this->stock($this->machine(), 3);
        app(LowStockAlertService::class)->sync();
        LowStockAlert::first()->update(['status' => 'acknowledged']);

        $stock->update(['quantity' => 0]);
        app(LowStockAlertService::class)->sync();

        $this->assertSame('active', LowStockAlert::first()->status);
        $this->assertSame('out_of_stock', LowStockAlert::first()->severity);
    }

    public function test_alerts_for_deactivated_machines_are_resolved(): void
    {
        $machine = $this->machine();
        $this->stock($machine, 1);
        app(LowStockAlertService::class)->sync();

        $machine->update(['is_active' => false]);
        app(LowStockAlertService::class)->sync();

        $this->assertSame('resolved', LowStockAlert::first()->status);
    }

    public function test_changing_the_default_threshold_is_used_everywhere(): void
    {
        $machine = $this->machine();
        $this->stock($machine, 8);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('low-stock.thresholds.update'), ['default_low_stock_threshold' => 10])->assertRedirect();

        $this->assertSame(1, LowStockAlert::where('status', 'active')->count());
        $this->actingAs($admin)->get(route('machines.index'))->assertOk()->assertSee('1 item');
    }

    public function test_alert_list_filters_and_requires_login(): void
    {
        $this->get(route('low-stock.index'))->assertRedirect(route('login'));

        $machine = $this->machine(['code' => 'VM-ONE']);
        $this->stock($machine, 0);
        $this->stock($machine, 2);
        app(LowStockAlertService::class)->sync($machine->id);
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->get(route('low-stock.index', ['severity' => 'out_of_stock']))
            ->assertOk()->assertSee('Out of stock')->assertSee('VM-ONE');
    }

    public function test_only_managers_can_acknowledge(): void
    {
        $this->stock($this->machine(), 1);
        app(LowStockAlertService::class)->sync();
        $alert = LowStockAlert::first();

        $this->actingAs(User::factory()->create(['role' => 'user']))->post(route('low-stock.acknowledge', $alert))->assertForbidden();
        $this->assertSame('active', $alert->fresh()->status);

        $this->actingAs(User::factory()->create(['role' => 'operator']))->post(route('low-stock.acknowledge', $alert))->assertRedirect();
        $this->assertSame('acknowledged', $alert->fresh()->status);
    }

    public function test_threshold_validation_rejects_negative_numbers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('low-stock.thresholds.update'), ['default_low_stock_threshold' => -1])
            ->assertSessionHasErrors('default_low_stock_threshold');
    }

    public function test_dashboard_lists_open_alerts(): void
    {
        $machine = $this->machine(['code' => 'VM-DASH']);
        $this->stock($machine, 0);
        app(LowStockAlertService::class)->sync($machine->id);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('dashboard'))
            ->assertOk()->assertSee('Open stock alerts')->assertSee('VM-DASH')
            ->assertSee('remaining / threshold');
        $this->actingAs(User::factory()->create(['role' => 'operator']))->get(route('dashboard'))
            ->assertOk()->assertSee('Item stock alerts')->assertSee('VM-DASH');
    }

    public function test_alert_keeps_its_trigger_snapshot_and_reopens_as_a_new_incident_after_recovery(): void
    {
        $stock = $this->stock($this->machine(), 5);
        $service = app(LowStockAlertService::class);
        $service->sync($stock->vending_machine_id);
        $first = LowStockAlert::firstOrFail();

        $stock->update(['quantity' => 2]);
        $service->sync($stock->vending_machine_id);
        $this->assertSame(5, $first->fresh()->quantity_at_trigger);
        $this->assertSame(2, $first->fresh()->current_quantity);
        $this->assertSame(1, $first->events()->count());

        $stock->update(['quantity' => 8]);
        $service->sync($stock->vending_machine_id);
        $this->assertSame('stock_recovered', $first->fresh()->resolution_reason);
        $this->assertNull($first->fresh()->open_stock_key);

        $stock->update(['quantity' => 1]);
        $service->sync($stock->vending_machine_id);
        $this->assertSame(2, LowStockAlert::count());
        $this->assertSame($stock->id, LowStockAlert::where('status', 'active')->firstOrFail()->open_stock_key);
    }

    public function test_admin_threshold_change_reconciles_immediately_and_operator_cannot_write_it(): void
    {
        $machine = $this->machine(['threshold' => 3]);
        $stock = $this->stock($machine, 8);
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get(route('low-stock.thresholds'))->assertOk()
            ->assertSee('An admin changes these rules.')->assertDontSee('Save changes');
        $this->put(route('low-stock.thresholds.update'), ['default_low_stock_threshold' => 10])
            ->assertForbidden();
        $this->patch(route('machines.update', $machine), [
            'name' => $machine->name, 'location' => $machine->location, 'threshold' => 10,
        ])->assertForbidden();
        $this->assertSame(0, LowStockAlert::count());

        $this->actingAs($admin)->patch(route('machines.update', $machine), [
            'name' => $machine->name, 'location' => $machine->location, 'threshold' => 10,
        ])->assertRedirect();
        $this->assertSame('active', LowStockAlert::firstOrFail()->status);
        $this->assertSame(10, LowStockAlert::first()->current_threshold);

        $this->put(route('low-stock.thresholds.update'), [
            'default_low_stock_threshold' => 5,
            'stocks' => [$stock->id => ['item_threshold' => 2]],
        ])->assertRedirect();
        $this->assertSame('resolved', LowStockAlert::first()->fresh()->status);
    }

    public function test_invalid_threshold_batch_rolls_back_all_values(): void
    {
        $machine = $this->machine();
        $stock = $this->stock($machine, 8);
        $admin = User::factory()->create(['role' => 'admin']);
        $originalDefault = VendigoSetting::defaultThreshold();

        $this->actingAs($admin)->put(route('low-stock.thresholds.update'), [
            'default_low_stock_threshold' => 10,
            'stocks' => [$stock->id => ['item_threshold' => 21]],
        ])->assertSessionHasErrors('stocks.'.$stock->id.'.item_threshold');
        $this->assertSame($originalDefault, VendigoSetting::defaultThreshold());
        $this->assertNull($stock->fresh()->item_threshold);
        $this->assertSame(0, LowStockAlert::count());
    }

    public function test_reading_alert_pages_does_not_create_alerts(): void
    {
        $machine = $this->machine();
        $this->stock($machine, 0);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->get(route('low-stock.index'))->assertOk();
        $this->assertSame(0, LowStockAlert::count());
        app(LowStockAlertService::class)->sync($machine->id);
        $this->assertSame(1, LowStockAlert::count());
    }

    public function test_machine_creation_opens_alert_and_an_operator_cannot_set_its_threshold(): void
    {
        $product = Product::factory()->create();
        $operator = User::factory()->create(['role' => 'operator']);
        $data = [
            'code' => 'VM-NEW-LOW', 'name' => 'New machine', 'location' => 'Dhaka',
            'stocks' => [$product->id => ['quantity' => 2, 'capacity' => 10]],
        ];

        $this->actingAs($operator)->post(route('machines.store'), $data + ['threshold' => 4])
            ->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('machines.store'), $data)->assertRedirect();
        $this->assertDatabaseHas('low_stock_alerts', [
            'product_id' => $product->id, 'status' => 'active', 'current_quantity' => 2,
        ]);
    }

    public function test_acknowledgement_records_actor_and_alert_history_is_visible_to_staff(): void
    {
        $stock = $this->stock($this->machine(), 1);
        app(LowStockAlertService::class)->sync($stock->vending_machine_id);
        $alert = LowStockAlert::firstOrFail();
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->post(route('low-stock.acknowledge', $alert))->assertRedirect();
        $this->assertSame($operator->id, $alert->fresh()->acknowledged_by);
        $this->assertNotNull($alert->fresh()->acknowledged_at);
        $this->get(route('low-stock.show', $alert))->assertOk()
            ->assertSee('At trigger')->assertSee('Acknowledged')->assertSee($operator->name);
        $this->assertSame(['opened', 'acknowledged'], $alert->events()->orderBy('id')->pluck('action')->all());
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('low-stock.show', $alert))->assertForbidden();
    }

    public function test_catalog_product_with_machine_stock_cannot_erase_alert_history(): void
    {
        $stock = $this->stock($this->machine(), 1);
        app(LowStockAlertService::class)->sync($stock->vending_machine_id);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->delete(route('products.destroy', $stock->product_id))
            ->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['id' => $stock->product_id]);
        $this->assertDatabaseCount('low_stock_alerts', 1);
    }
}

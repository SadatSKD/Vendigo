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

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('dashboard'))
            ->assertOk()->assertSee('Low-stock attention required')->assertSee('VM-DASH');
    }
}

<?php

namespace Tests\Feature;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MachineManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_edit_details_but_address_change_requires_a_pin_decision(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $machine = VendingMachine::create([
            'code' => 'VM-EDIT', 'name' => 'Old name', 'location' => 'Old entrance',
            'latitude' => 23.7806, 'longitude' => 90.4070,
        ]);
        $this->actingAs($operator)->get(route('machines.edit', $machine))->assertOk()
            ->assertSee('Choose entrance on map')->assertSee('Contact person');

        $data = ['name' => 'New name', 'location' => 'New entrance', 'model' => 'VendPro X2', 'contact_person' => 'Site Manager'];
        $this->patch(route('machines.update', $machine), $data)->assertSessionHasErrors('pin_decision');
        $this->patch(route('machines.location.update', $machine), ['location' => 'New entrance'])
            ->assertSessionHasErrors('pin_decision');
        $this->patch(route('machines.update', $machine), $data + ['pin_decision' => 'clear'])
            ->assertRedirect(route('machines.show', $machine));
        $this->assertDatabaseHas('vending_machines', [
            'id' => $machine->id, 'code' => 'VM-EDIT', 'name' => 'New name', 'model' => 'VendPro X2',
            'contact_person' => 'Site Manager', 'latitude' => null, 'longitude' => null,
        ]);
        $this->actingAs(User::factory()->create(['role' => 'replenisher']))
            ->patch(route('machines.update', $machine), $data)->assertForbidden();
    }

    public function test_machine_list_filters_lifecycle_and_forms_keep_manual_map_fallback(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $active = VendingMachine::create(['code' => 'VM-LIVE', 'name' => 'Live', 'location' => 'Dhaka']);
        $inactive = VendingMachine::create([
            'code' => 'VM-OFF', 'name' => 'Closed', 'location' => 'Banani',
            'is_active' => false, 'deactivated_at' => now(),
        ]);
        $this->actingAs($operator)->get(route('machines.index'))->assertOk()
            ->assertSee($active->code)->assertDontSee($inactive->code);
        $this->get(route('machines.index', ['status' => 'deactivated']))->assertOk()
            ->assertSee($inactive->code)->assertDontSee($active->code);

        config()->set('services.google_maps.browser_key', 'browser-test-key');
        $this->get(route('machines.create'))->assertOk()->assertSee('data-machine-map', false);
        $this->get(route('machines.edit', $active))->assertOk()->assertSee('data-machine-map', false);
        config()->set('services.google_maps.browser_key', null);
        $this->get(route('machines.create'))->assertOk()->assertSee('Map unavailable')
            ->assertSee('name="location"', false)->assertDontSee('data-machine-map', false);
    }

    public function test_admin_deactivation_cancels_pending_work_and_resolves_alerts_without_erasing_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $worker = User::factory()->create(['role' => 'replenisher']);
        $machine = VendingMachine::create(['code' => 'VM-SHUT', 'name' => 'Lobby', 'location' => 'Dhaka']);
        $product = Product::factory()->create();
        MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => 0, 'capacity' => 10]);
        $alert = LowStockAlert::create([
            'vending_machine_id' => $machine->id, 'product_id' => $product->id,
            'quantity_at_trigger' => 0, 'threshold_at_trigger' => 2,
            'severity' => 'out_of_stock', 'status' => 'active', 'triggered_at' => now(),
        ]);
        $pending = Replenishment::create([
            'reference' => 'RH-SHUT-1', 'vending_machine_id' => $machine->id,
            'assigned_to' => $worker->id, 'status' => 'pending',
        ]);
        $completed = Replenishment::create([
            'reference' => 'RH-SHUT-2', 'vending_machine_id' => $machine->id,
            'status' => 'completed', 'completed_at' => now(),
        ]);

        $this->actingAs($operator)->post(route('machines.deactivate', $machine), [
            'reason' => 'Site closed for repair', 'confirmation' => '1',
        ])->assertForbidden();
        $this->actingAs($admin)->post(route('machines.deactivate', $machine), [
            'reason' => 'Site closed for repair', 'confirmation' => '1',
        ])->assertRedirect(route('machines.show', $machine));

        $this->assertFalse($machine->fresh()->is_active);
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('completed', $completed->fresh()->status);
        $this->assertSame('resolved', $alert->fresh()->status);
        $this->assertDatabaseHas('machine_lifecycle_events', ['vending_machine_id' => $machine->id, 'action' => 'deactivated']);
        $this->assertDatabaseCount('notifications', 1);
        $this->get(route('fleet.index'))->assertDontSee('VM-SHUT');
        $this->actingAs($worker)->post(route('replenishments.complete', $pending), ['duration_minutes' => 1])
            ->assertStatus(422);
        $this->actingAs($admin)->post(route('machines.deactivate', $machine), [
            'reason' => 'Site closed for repair', 'confirmation' => '1',
        ])->assertStatus(409);
        $this->post(route('machines.activate', $machine), ['activation_confirmed' => '1'])->assertStatus(409);
        $this->assertDatabaseCount('machine_lifecycle_events', 1);
    }

    public function test_reactivation_needs_admin_confirmation_and_does_not_restore_cancelled_tasks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $machine = VendingMachine::create(['code' => 'VM-BACK', 'name' => 'Lobby', 'location' => 'Dhaka']);
        $product = Product::factory()->create();
        MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => 4, 'capacity' => 10]);
        $pending = Replenishment::create(['reference' => 'RH-BACK-1', 'vending_machine_id' => $machine->id]);
        $this->actingAs($admin)->post(route('machines.deactivate', $machine), [
            'reason' => 'Temporary maintenance', 'confirmation' => '1',
        ])->assertRedirect();
        $this->post(route('machines.reactivate', $machine), [])->assertSessionHasErrors('setup_confirmed');
        $this->post(route('machines.reactivate', $machine), ['setup_confirmed' => '1'])->assertRedirect();
        $this->assertTrue($machine->fresh()->is_active);
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertDatabaseHas('machine_lifecycle_events', ['vending_machine_id' => $machine->id, 'action' => 'reactivated']);
        $this->assertDatabaseCount('machine_lifecycle_events', 2);
    }
}

<?php

namespace Tests\Feature;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_staff_role_lands_on_a_distinct_home_with_working_navigation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $operator = User::factory()->create(['role' => 'operator']);
        $field = User::factory()->create(['role' => 'replenisher']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard.admin')
            ->assertSee('Owner Overview')->assertSee('Legacy Purchases')->assertDontSee('My Stops');
        $this->actingAs($operator)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard.operator')
            ->assertSee('Operations Today')->assertSee('Product Catalog')->assertDontSee('Legacy Purchases');
        $this->actingAs($field)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard.replenisher')
            ->assertSee('Assigned stops')->assertSee('My Stops')->assertDontSee('Product Catalog');
    }

    public function test_field_home_and_stop_detail_show_only_the_assigned_workers_tasks(): void
    {
        $field = User::factory()->create(['role' => 'replenisher']);
        $other = User::factory()->create(['role' => 'replenisher']);
        $machine = VendingMachine::create(['code' => 'VM-MINE', 'name' => 'My Machine', 'location' => 'Lobby']);
        $otherMachine = VendingMachine::create(['code' => 'VM-OTHER', 'name' => 'Other Machine', 'location' => 'Hall']);
        $mine = Replenishment::create(['reference' => 'RH-MINE01', 'vending_machine_id' => $machine->id, 'assigned_to' => $field->id]);
        $otherTask = Replenishment::create(['reference' => 'RH-OTHER1', 'vending_machine_id' => $otherMachine->id, 'assigned_to' => $other->id]);

        $this->actingAs($field)->get(route('dashboard'))->assertOk()->assertSee('VM-MINE')->assertDontSee('VM-OTHER');
        $this->actingAs($field)->get(route('field.stops', ['q' => 'Other']))->assertOk()->assertDontSee('RH-OTHER1');
        $this->actingAs($field)->get(route('replenishments.show', $mine))->assertOk();
        $this->actingAs($field)->get(route('replenishments.show', $otherTask))->assertForbidden();
        $this->actingAs($field)->get(route('replenishments.index'))->assertForbidden();
        $this->actingAs($field)->get(route('replenishments.export'))->assertForbidden();
    }

    public function test_operator_can_manage_catalog_but_field_and_legacy_accounts_cannot(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $field = User::factory()->create(['role' => 'replenisher']);
        $legacy = User::factory()->create(['role' => 'user']);

        $this->actingAs($operator)->get(route('products.index'))->assertOk();
        $this->actingAs($field)->get(route('products.index'))->assertForbidden();
        $this->actingAs($legacy)->get(route('dashboard'))->assertOk()->assertViewIs('dashboard.legacy');
        $this->actingAs($legacy)->get(route('fleet.index'))->assertOk();
        $this->actingAs($legacy)->get(route('machines.index'))->assertForbidden();
        $this->actingAs($legacy)->get(route('field.stops'))->assertForbidden();
    }

    public function test_fleet_search_and_machine_detail_work_for_field_staff(): void
    {
        $field = User::factory()->create(['role' => 'replenisher']);
        $machine = VendingMachine::create(['code' => 'VM-GULSHAN', 'name' => 'Gulshan Point', 'location' => 'Gulshan 1']);
        VendingMachine::create(['code' => 'VM-BANANI', 'name' => 'Banani Point', 'location' => 'Banani']);
        $product = Product::factory()->create(['name' => 'Water']);
        MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => 2, 'capacity' => 20]);

        $this->actingAs($field)->get(route('fleet.index', ['q' => 'Gulshan']))->assertOk()
            ->assertSee('VM-GULSHAN')->assertDontSee('VM-BANANI');
        $this->actingAs($field)->get(route('machines.show', $machine))->assertOk()
            ->assertSee('Slots & stock')->assertSee('Water')->assertDontSee('Stock alerts');
    }

    public function test_machine_map_preview_distinguishes_unverified_and_verified_pins(): void
    {
        config()->set('services.google_maps.browser_key', 'test-browser-key');
        $manager = User::factory()->create(['role' => 'operator']);
        $field = User::factory()->create(['role' => 'replenisher']);
        $machine = VendingMachine::create(['code' => 'VM-MAP', 'name' => 'Map machine', 'location' => 'Bashundhara, Dhaka']);

        $this->actingAs($manager)->get(route('machines.show', $machine))->assertOk()
            ->assertSee('Location preview')->assertSee('data-machine-map', false)
            ->assertSee('Area overview only')->assertSee('data-machine-location-form', false);

        $machine->update(['latitude' => 23.7806, 'longitude' => 90.4070]);
        $this->actingAs($field)->get(route('machines.show', $machine))->assertOk()
            ->assertSee('Verified machine pin')->assertSee('data-latitude="23.7806000"', false)
            ->assertDontSee('data-machine-location-form', false);

        config()->set('services.google_maps.browser_key', null);
        $this->get(route('machines.show', $machine))->assertOk()
            ->assertSee('Map preview is unavailable')->assertSee('Navigate to machine');
    }
}

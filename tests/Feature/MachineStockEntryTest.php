<?php

namespace Tests\Feature;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MachineStockEntryTest extends TestCase
{
    use RefreshDatabase;

    private function machineWithStock(int $quantity = 5): array
    {
        $machine = VendingMachine::create(['code' => 'VM-STOCK', 'name' => 'Stock test', 'location' => 'Dhaka']);
        $product = Product::factory()->create();
        $stock = MachineProductStock::create([
            'vending_machine_id' => $machine->id, 'product_id' => $product->id,
            'quantity' => $quantity, 'capacity' => 10,
        ]);
        return [$machine, $stock];
    }

    public function test_initial_stock_is_attributed_and_capacity_is_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = Product::factory()->create();
        $payload = [
            'code' => 'VM-NEW-STOCK', 'name' => 'New machine', 'location' => 'Dhaka',
            'stocks' => [$product->id => ['quantity' => 4, 'capacity' => 10]],
        ];
        $this->actingAs($admin)->post(route('machines.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('machine_stock_entries', [
            'source' => 'initial', 'quantity_before' => null, 'quantity_after' => 4, 'actor_user_id' => $admin->id,
        ]);
        $this->post(route('machines.store'), $payload)->assertSessionHasErrors('code');
        $payload['code'] = 'VM-OVER-CAP';
        $payload['stocks'][$product->id]['quantity'] = 11;
        $this->post(route('machines.store'), $payload)->assertSessionHasErrors();
        $this->assertDatabaseMissing('vending_machines', ['code' => 'VM-OVER-CAP']);
    }

    public function test_manager_records_manual_counts_and_history_without_refreshing_device_contact(): void
    {
        [$machine, $stock] = $this->machineWithStock();
        $manager = User::factory()->create(['role' => 'operator']);
        $this->actingAs($manager)->get(route('machines.stock.edit', $machine))->assertOk()->assertSee('Count now');
        $this->post(route('machines.stock.update', $machine), [
            'reason' => 'Physical count',
            'items' => [$stock->id => ['expected_quantity' => 5, 'quantity' => 2]],
        ])->assertRedirect(route('machines.show', $machine));
        $this->assertSame(2, $stock->fresh()->quantity);
        $this->assertNull($machine->fresh()->last_reported_at);
        $this->assertDatabaseHas('low_stock_alerts', [
            'vending_machine_id' => $machine->id, 'product_id' => $stock->product_id, 'status' => 'active',
        ]);
        $this->assertDatabaseHas('machine_stock_entries', [
            'vending_machine_id' => $machine->id, 'source' => 'manual', 'actor_user_id' => $manager->id,
            'quantity_before' => 5, 'quantity_after' => 2, 'delta' => -3,
        ]);
        $this->get(route('machines.stock.history', [$machine, 'source' => 'manual']))
            ->assertOk()->assertSee('Physical count');
    }

    public function test_manual_batch_rejects_stale_and_over_capacity_counts_without_partial_writes(): void
    {
        [$machine, $stock] = $this->machineWithStock();
        $secondProduct = Product::factory()->create();
        $secondStock = MachineProductStock::create([
            'vending_machine_id' => $machine->id, 'product_id' => $secondProduct->id,
            'quantity' => 6, 'capacity' => 10,
        ]);
        $manager = User::factory()->create(['role' => 'admin']);
        $this->actingAs($manager)->post(route('machines.stock.update', $machine), [
            'reason' => 'Physical count',
            'items' => [
                $stock->id => ['expected_quantity' => 5, 'quantity' => 3],
                $secondStock->id => ['expected_quantity' => 4, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors();
        $this->post(route('machines.stock.update', $machine), [
            'reason' => 'Physical count',
            'items' => [$stock->id => ['expected_quantity' => 5, 'quantity' => 11]],
        ])->assertSessionHasErrors();
        $this->assertSame(5, $stock->fresh()->quantity);
        $this->assertSame(6, $secondStock->fresh()->quantity);
        $this->assertDatabaseCount('machine_stock_entries', 0);
        $this->actingAs(User::factory()->create(['role' => 'replenisher']))
            ->post(route('machines.stock.update', $machine), [
                'reason' => 'Physical count', 'items' => [$stock->id => ['expected_quantity' => 5, 'quantity' => 2]],
            ])->assertForbidden();
    }

    public function test_machine_report_is_scoped_idempotent_and_updates_contact_only_when_accepted(): void
    {
        [$machine, $stock] = $this->machineWithStock();
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->post(route('machines.credentials.store', $machine), ['name' => 'Simulator']);
        $response->assertRedirect();
        $token = $response->getSession()->get('machine_token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseCount('machine_api_credentials', 1);
        $report = [
            'report_id' => (string) Str::uuid(), 'reported_at' => now()->utc()->toIso8601String(),
            'items' => [['product_id' => $stock->product_id, 'quantity' => 0]],
        ];
        $this->postJson('/api/v1/machine/stock-reports', $report)->assertUnauthorized();
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $report)
            ->assertOk()->assertJsonPath('accepted_items', 1)->assertJsonPath('duplicate', false);
        $this->assertSame(0, $stock->fresh()->quantity);
        $this->withToken($token)->postJson('/api/v1/machine/heartbeat')->assertOk();
        $this->assertNotNull($machine->fresh()->last_stock_reported_at);
        $this->assertNotNull($machine->fresh()->last_reported_at);
        $this->assertDatabaseHas('machine_stock_entries', [
            'source' => 'device', 'quantity_before' => 5, 'quantity_after' => 0,
        ]);
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $report)
            ->assertOk()->assertJsonPath('duplicate', true);
        $this->assertDatabaseCount('machine_stock_entries', 1);
        $changed = $report;
        $changed['items'][0]['quantity'] = 1;
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $changed)->assertStatus(409);
        $this->assertSame(0, $stock->fresh()->quantity);
    }

    public function test_machine_report_rejects_incomplete_snapshot_and_revoked_token(): void
    {
        [$machine, $stock] = $this->machineWithStock();
        $second = Product::factory()->create();
        MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $second->id, 'quantity' => 4, 'capacity' => 10]);
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->post(route('machines.credentials.store', $machine), ['name' => 'Simulator']);
        $token = $response->getSession()->get('machine_token');
        $report = [
            'report_id' => (string) Str::uuid(), 'reported_at' => now()->utc()->toIso8601String(),
            'items' => [['product_id' => $stock->product_id, 'quantity' => 2]],
        ];
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $report)->assertUnprocessable();
        $this->assertDatabaseCount('machine_stock_reports', 0);
        $this->assertSame(5, $stock->fresh()->quantity);
        $credential = \App\Models\MachineApiCredential::firstOrFail();
        $this->post(route('machines.credentials.revoke', [$machine, $credential]))->assertRedirect();
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $report)->assertUnauthorized();
    }

    public function test_machine_token_cannot_write_another_machines_products(): void
    {
        [$first, $firstStock] = $this->machineWithStock();
        $other = VendingMachine::create(['code' => 'VM-OTHER', 'name' => 'Other machine', 'location' => 'Dhaka']);
        $otherProduct = Product::factory()->create();
        $otherStock = MachineProductStock::create([
            'vending_machine_id' => $other->id, 'product_id' => $otherProduct->id,
            'quantity' => 7, 'capacity' => 10,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->post(route('machines.credentials.store', $first), ['name' => 'First machine']);
        $token = $response->getSession()->get('machine_token');
        $report = [
            'report_id' => (string) Str::uuid(), 'reported_at' => now()->utc()->toIso8601String(),
            'items' => [['product_id' => $otherStock->product_id, 'quantity' => 0]],
        ];
        $this->withToken($token)->postJson('/api/v1/machine/stock-reports', $report)->assertUnprocessable();
        $this->assertSame(5, $firstStock->fresh()->quantity);
        $this->assertSame(7, $otherStock->fresh()->quantity);
        $this->assertDatabaseCount('machine_stock_reports', 0);
    }
}

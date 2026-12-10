<?php

namespace Tests\Feature;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReplenisherMobileTest extends TestCase
{
    use RefreshDatabase;

    private function stop(User $worker, string $code = 'VM-FIELD', ?string $date = null): array
    {
        $machine = VendingMachine::create(['code' => $code, 'name' => 'Field machine', 'location' => 'Gulshan 1, Dhaka']);
        $product = Product::factory()->create(['name' => 'Water pack']);
        $stock = MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => 2, 'capacity' => 20]);
        $task = Replenishment::create([
            'reference' => 'RH-'.$code,
            'vending_machine_id' => $machine->id,
            'assigned_to' => $worker->id,
            'service_date' => $date,
            'status' => 'pending',
        ]);
        $item = $task->items()->create(['product_id' => $product->id, 'quantity_before' => 2, 'quantity_added' => 18, 'quantity_after' => 20]);

        return [$task, $item, $stock, $machine];
    }

    public function test_today_list_separates_upcoming_and_overdue_assigned_stops(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        $today = now('Asia/Dhaka');
        $this->stop($worker, 'VM-TODAY', $today->toDateString());
        $this->stop($worker, 'VM-EARLY', $today->copy()->subDay()->toDateString());
        $this->stop($worker, 'VM-LATER', $today->copy()->addDay()->toDateString());

        $this->actingAs($worker)->get(route('field.stops'))->assertOk()
            ->assertSee('VM-TODAY')->assertDontSee('VM-EARLY')->assertDontSee('VM-LATER');
        $this->get(route('field.stops', ['tab' => 'overdue']))->assertOk()
            ->assertSee('VM-EARLY')->assertDontSee('VM-TODAY');
        $this->get(route('field.stops', ['tab' => 'upcoming']))->assertOk()
            ->assertSee('VM-LATER')->assertDontSee('VM-TODAY');
    }

    public function test_all_tab_shows_past_receipts_while_unassigned_plans_wait_for_dispatch(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$old] = $this->stop($worker, 'VM-PAST', now('Asia/Dhaka')->subWeek()->toDateString());
        $old->update(['status' => 'completed', 'completed_by' => $worker->id,
            'completed_at' => now()->subWeek()]);
        [$waiting] = $this->stop($worker, 'VM-WAIT');
        $waiting->update(['assigned_to' => null]);

        $this->actingAs($worker)->get(route('field.stops', ['tab' => 'all']))->assertOk()
            ->assertSee('VM-PAST')->assertDontSee('VM-WAIT')
            ->assertSee('awaiting dispatch assignment');
        $this->get(route('field.stops', ['tab' => 'completed']))->assertOk()->assertSee('VM-PAST');
        $this->get(route('field.stops', ['tab' => 'today']))->assertOk()->assertDontSee('VM-PAST');
    }

    public function test_operator_cannot_submit_workers_checklist_and_today_shows_completed_receipt(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        $operator = User::factory()->create(['role' => 'operator']);
        [$task, $item] = $this->stop($worker, 'VM-HANDOFF', now('Asia/Dhaka')->toDateString());
        $lines = [$item->id => ['quantity' => 3, 'checked' => 1]];

        $this->actingAs($operator)->get(route('replenishments.show', $task))->assertOk()
            ->assertDontSee('Complete stop and update stock');
        $this->post(route('replenishments.progress', $task), ['items' => $lines])->assertForbidden();
        $this->post(route('replenishments.complete', $task), [
            'items' => $lines, 'duration_minutes' => 5,
        ])->assertForbidden();
        $this->actingAs($worker)->get(route('field.stops', ['tab' => 'today']))
            ->assertOk()->assertSee($task->reference)->assertSee('Open checklist');
        $this->post(route('replenishments.complete', $task), [
            'items' => $lines, 'duration_minutes' => 5,
        ])->assertRedirect();
        $this->get(route('field.stops', ['tab' => 'today']))
            ->assertOk()->assertSee($task->reference)->assertSee('View receipt');
    }

    public function test_draft_checklist_persists_without_posting_stock_then_completes_once(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task, $item, $stock] = $this->stop($worker);
        $lines = [$item->id => ['quantity' => 7, 'checked' => 1]];

        $this->actingAs($worker)->post(route('replenishments.progress', $task), ['items' => $lines])->assertRedirect();
        $this->assertSame(2, $stock->fresh()->quantity);
        $this->assertSame(7, $item->fresh()->actual_quantity_added);
        $this->assertNotNull($item->fresh()->checked_at);
        $this->get(route('replenishments.show', $task))->assertOk()->assertSee('Restock checklist')->assertSee('value="7"', false);

        $this->post(route('replenishments.complete', $task), ['items' => $lines, 'duration_minutes' => 12])
            ->assertRedirect(route('replenishments.show', $task));
        $this->assertSame(9, $stock->fresh()->quantity);
        $this->assertSame(7, $item->fresh()->quantity_added);
        $this->post(route('replenishments.complete', $task), ['items' => $lines, 'duration_minutes' => 12])->assertStatus(422);
        $this->assertSame(9, $stock->fresh()->quantity);
    }

    public function test_completion_requires_every_line_and_zero_quantity_reason(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task, $item, $stock] = $this->stop($worker);

        $this->actingAs($worker)->post(route('replenishments.complete', $task), [
            'items' => [$item->id => ['quantity' => 0, 'checked' => 1]], 'duration_minutes' => 5,
        ])->assertSessionHasErrors('items.'.$item->id);
        $this->assertSame(2, $stock->fresh()->quantity);

        $this->post(route('replenishments.complete', $task), [
            'items' => [$item->id => ['quantity' => 0, 'checked' => 1, 'exception_reason' => 'No water in van']],
            'duration_minutes' => 5,
        ])->assertRedirect();
        $this->assertSame('No water in van', $item->fresh()->exception_reason);
        $this->assertSame(2, $stock->fresh()->quantity);
    }

    public function test_stale_second_slot_rolls_back_every_stock_change(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task, $first, $firstStock, $machine] = $this->stop($worker);
        $secondProduct = Product::factory()->create();
        $secondStock = MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $secondProduct->id, 'quantity' => 18, 'capacity' => 20]);
        $second = $task->items()->create(['product_id' => $secondProduct->id, 'quantity_before' => 18, 'quantity_added' => 2, 'quantity_after' => 20]);

        $this->actingAs($worker)->post(route('replenishments.complete', $task), [
            'items' => [
                $first->id => ['quantity' => 5, 'checked' => 1],
                $second->id => ['quantity' => 5, 'checked' => 1],
            ],
            'duration_minutes' => 8,
        ])->assertSessionHasErrors('items.'.$second->id);

        $this->assertSame(2, $firstStock->fresh()->quantity);
        $this->assertSame(18, $secondStock->fresh()->quantity);
        $this->assertSame('pending', $task->fresh()->status);
    }

    public function test_missing_checklist_line_and_removed_slot_block_completion(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task, $first, $firstStock, $machine] = $this->stop($worker);
        $product = Product::factory()->create();
        $removedStock = MachineProductStock::create(['vending_machine_id' => $machine->id, 'product_id' => $product->id, 'quantity' => 1, 'capacity' => 20]);
        $second = $task->items()->create(['product_id' => $product->id, 'quantity_before' => 1, 'quantity_added' => 19, 'quantity_after' => 20]);

        $this->actingAs($worker)->post(route('replenishments.complete', $task), [
            'items' => [$first->id => ['quantity' => 3, 'checked' => 1]], 'duration_minutes' => 4,
        ])->assertSessionHasErrors('items');

        $removedStock->delete();
        $this->post(route('replenishments.complete', $task), [
            'items' => [
                $first->id => ['quantity' => 3, 'checked' => 1],
                $second->id => ['quantity' => 3, 'checked' => 1],
            ],
            'duration_minutes' => 4,
        ])->assertSessionHasErrors('items.'.$second->id);
        $this->assertSame(2, $firstStock->fresh()->quantity);
        $this->assertSame('pending', $task->fresh()->status);
    }

    public function test_machine_pin_can_be_set_only_by_manager_and_directions_uses_it(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        $manager = User::factory()->create(['role' => 'operator']);
        [, , , $machine] = $this->stop($worker);
        $payload = ['location' => 'Verified entrance, Dhaka', 'latitude' => 23.7806, 'longitude' => 90.4070];

        $this->actingAs($worker)->patch(route('machines.location.update', $machine), $payload)->assertForbidden();
        $this->actingAs($manager)->patch(route('machines.location.update', $machine), $payload)->assertRedirect();
        $this->assertStringContainsString('23.7806000%2C90.4070000', $machine->fresh()->directionsUrl());
    }

    public function test_other_worker_cannot_save_or_fetch_route_and_reassignment_clears_draft(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        $other = User::factory()->create(['role' => 'replenisher']);
        $manager = User::factory()->create(['role' => 'operator']);
        [$task, $item] = $this->stop($worker);
        $lines = [$item->id => ['quantity' => 6, 'checked' => 1]];

        $this->actingAs($other)->post(route('replenishments.progress', $task), ['items' => $lines])->assertForbidden();
        $this->postJson(route('replenishments.travel-time', $task), ['latitude' => 23.78, 'longitude' => 90.41])->assertForbidden();
        $this->actingAs($worker)->post(route('replenishments.progress', $task), ['items' => $lines])->assertRedirect();
        $this->actingAs($manager)->post(route('replenishments.assign', $task), ['assigned_to' => $other->id])->assertSessionHasErrors('reset_progress');
        $this->assertNotNull($item->fresh()->checked_at);
        $this->actingAs($manager)->post(route('replenishments.assign', $task), ['assigned_to' => $other->id, 'reset_progress' => 1])->assertRedirect();
        $this->assertNull($item->fresh()->checked_at);
        $this->assertNull($item->fresh()->actual_quantity_added);
    }

    public function test_route_request_returns_preview_path_without_exposing_the_server_key(): void
    {
        config()->set('services.google_maps.demo_key', 'test-key');
        $encodedPolyline = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 4200,
            'duration' => '780s',
            'polyline' => ['encodedPolyline' => $encodedPolyline],
        ]]])]);
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task, , , $machine] = $this->stop($worker);

        $this->actingAs($worker)->get(route('replenishments.show', $task))->assertOk()->assertDontSee('test-key');
        Http::assertNothingSent();
        $this->postJson(route('replenishments.travel-time', $task), ['latitude' => 23.78, 'longitude' => 90.41])
            ->assertOk()->assertJson(['distance_km' => 4.2, 'duration_minutes' => 13, 'encoded_polyline' => $encodedPolyline]);
        Http::assertSent(fn ($request) => $request->hasHeader('X-Goog-Api-Key', 'test-key')
            && $request->hasHeader('X-Goog-FieldMask', 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline'));
        $this->assertStringContainsString('/maps/dir/?', $machine->directionsUrl());
        $this->assertStringContainsString('destination=', $machine->directionsUrl());
    }

    public function test_stop_page_shows_map_preview_only_with_a_browser_key(): void
    {
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task] = $this->stop($worker);

        config()->set('services.google_maps.browser_key', 'browser-test-key');
        $this->actingAs($worker)->get(route('replenishments.show', $task))->assertOk()
            ->assertSee('data-route-map', false)
            ->assertSee('browser-test-key');

        config()->set('services.google_maps.browser_key', null);
        $this->get(route('replenishments.show', $task))->assertOk()
            ->assertDontSee('data-route-map', false)
            ->assertSee('Preview route');
    }

    public function test_route_estimate_still_works_when_google_omits_the_preview_path(): void
    {
        config()->set('services.google_maps.demo_key', 'test-key');
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 1000, 'duration' => '300s',
        ]]])]);
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task] = $this->stop($worker);

        $this->actingAs($worker)->postJson(route('replenishments.travel-time', $task), [
            'origin_address' => 'Banani, Dhaka',
        ])->assertOk()->assertJson([
            'distance_km' => 1.0,
            'duration_minutes' => 5,
            'encoded_polyline' => null,
        ]);
    }

    public function test_route_error_keeps_navigation_available(): void
    {
        config()->set('services.google_maps.demo_key', 'test-key');
        Http::fake(['routes.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota']], 429)]);
        $worker = User::factory()->create(['role' => 'replenisher']);
        [$task] = $this->stop($worker);

        $this->actingAs($worker)->postJson(route('replenishments.travel-time', $task), ['origin_address' => 'Banani, Dhaka'])
            ->assertStatus(503)->assertJsonPath('message', 'Travel time is unavailable. Use Navigate to open Google Maps.');
        $this->get(route('replenishments.show', $task))->assertOk()->assertSee('Navigate');
    }
}

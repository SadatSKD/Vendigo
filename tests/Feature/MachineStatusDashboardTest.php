<?php

namespace Tests\Feature;

use App\Models\MachineProductStock;
use App\Models\Product;
use App\Models\User;
use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MachineStatusDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function machine(string $code, int $quantity, array $attributes = [], array $stockAttributes = []): VendingMachine
    {
        $machine = VendingMachine::create($attributes + [
            'code' => $code,
            'name' => $code,
            'location' => 'Dhaka',
            'last_reported_at' => now(),
        ]);
        $product = Product::factory()->create();

        MachineProductStock::create($stockAttributes + [
            'vending_machine_id' => $machine->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'capacity' => 20,
        ]);

        return $machine;
    }

    public function test_every_signed_in_role_sees_all_four_machine_statuses(): void
    {
        $this->travelTo(now()->startOfSecond());
        VendigoSetting::current()->update(['offline_after_hours' => 2]);
        $this->machine('VM-NORMAL', 12);
        $this->machine('VM-EMPTY', 0);
        $this->machine('VM-LOW', 3);
        $this->machine('VM-OFFLINE', 0, ['last_reported_at' => now()->subHours(3)]);

        $this->get(route('fleet.index'))->assertRedirect(route('login'));

        foreach (['admin', 'operator', 'replenisher', 'user'] as $role) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))->get(route('fleet.index'));

            $response->assertOk()
                ->assertSee('data-status="normal"', false)
                ->assertSee('data-status="out_of_stock"', false)
                ->assertSee('data-status="needs_restocking"', false)
                ->assertSee('data-status="offline"', false)
                ->assertViewHas('statusCounts', [
                    'normal' => 1,
                    'out_of_stock' => 1,
                    'offline' => 1,
                    'needs_restocking' => 1,
                ]);
        }
    }

    public function test_status_filter_keeps_fleet_counts_and_shows_only_matching_machines(): void
    {
        $this->machine('VM-NORMAL', 12);
        $this->machine('VM-LOW', 3);
        $this->machine('VM-OFFLINE', 0, ['last_reported_at' => now()->subHours(3)]);
        $user = User::factory()->create(['role' => 'replenisher']);

        $this->actingAs($user)->get(route('fleet.index', ['status' => 'offline']))
            ->assertOk()
            ->assertSee('data-status="offline"', false)
            ->assertDontSee('data-status="normal"', false)
            ->assertDontSee('data-status="needs_restocking"', false)
            ->assertSee('data-refresh-ms="60000"', false)
            ->assertViewHas('machineCount', 3)
            ->assertViewHas('machines', fn ($machines) => $machines->pluck('code')->all() === ['VM-OFFLINE'])
            ->assertViewHas('statusCounts', fn (array $counts) => $counts['offline'] === 1 && $counts['normal'] === 1);
    }

    public function test_reporting_cutoff_and_first_report_grace_period(): void
    {
        $this->travelTo(now()->startOfSecond());
        VendigoSetting::current()->update(['offline_after_hours' => 2]);
        $this->machine('VM-ON-TIME', 12, ['last_reported_at' => now()->subMinutes(119)]);
        $this->machine('VM-AT-CUTOFF', 12, ['last_reported_at' => now()->subHours(2)]);
        $new = $this->machine('VM-NEW', 12, ['last_reported_at' => null]);
        $old = $this->machine('VM-NEVER-REPORTED', 12, ['last_reported_at' => null]);
        $old->forceFill(['created_at' => now()->subHours(3)])->save();

        $response = $this->actingAs(User::factory()->create(['role' => 'operator']))->get(route('fleet.index'));
        $statuses = $response->viewData('machines')->pluck('status', 'code');

        $this->assertSame('normal', $statuses['VM-ON-TIME']);
        $this->assertSame('offline', $statuses['VM-AT-CUTOFF']);
        $this->assertSame('normal', $statuses[$new->code]);
        $this->assertSame('offline', $statuses[$old->code]);
    }

    public function test_item_threshold_overrides_machine_and_default_thresholds(): void
    {
        VendigoSetting::current()->update(['default_low_stock_threshold' => 5]);
        $this->machine('VM-MACHINE-THRESHOLD', 8, ['threshold' => 10]);
        $this->machine('VM-ITEM-OVERRIDE', 8, ['threshold' => 10], ['item_threshold' => 3]);

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('fleet.index'));
        $statuses = $response->viewData('machines')->pluck('status', 'code');

        $this->assertSame('needs_restocking', $statuses['VM-MACHINE-THRESHOLD']);
        $this->assertSame('normal', $statuses['VM-ITEM-OVERRIDE']);
    }

    public function test_fleet_includes_more_than_six_active_machines_and_excludes_inactive_ones(): void
    {
        foreach (range(1, 8) as $number) {
            $this->machine(sprintf('VM-%02d', $number), 12);
        }
        $this->machine('VM-INACTIVE', 0, ['is_active' => false]);

        $this->actingAs(User::factory()->create(['role' => 'replenisher']))->get(route('fleet.index'))
            ->assertOk()
            ->assertSee('VM-08')
            ->assertDontSee('VM-INACTIVE')
            ->assertViewHas('machineCount', 8);
    }

    public function test_machine_location_and_report_age_filters_keep_counts_for_the_full_fleet(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->machine('VM-RECENT', 12, ['location' => 'Banani', 'last_reported_at' => now()->subMinutes(20)]);
        $old = $this->machine('VM-OLD', 12, ['location' => 'Gulshan', 'last_reported_at' => now()->subHours(3)]);

        $response = $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('fleet.index', ['location' => 'Gulshan', 'age' => '2']));

        $response->assertOk()->assertSee('VM-OLD')->assertDontSee('VM-RECENT')
            ->assertViewHas('machineCount', 2)
            ->assertViewHas('machines', fn ($machines) => $machines->pluck('id')->all() === [$old->id]);
    }
}

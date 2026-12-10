<?php

namespace Tests\Feature;

use App\Models\MachinePlacementApplication;
use App\Models\Product;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MachinePlacementApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function completeSite(): array
    {
        return [
            'venue_name' => 'Banani Office', 'venue_type' => 'office', 'address' => 'Road 11, Banani',
            'area' => 'Banani', 'city' => 'Dhaka', 'site_contact_name' => 'Site Manager',
            'site_contact_phone' => '01712345678', 'daily_visitors_band' => '150_299',
            'power_available' => 'yes', 'access_hours' => 'Sun–Thu 9–6',
            'preferred_products' => ['snacks', 'drinks'],
        ];
    }

    private function submittedApplication(User $host): MachinePlacementApplication
    {
        $application = MachinePlacementApplication::create($this->completeSite() + [
            'reference' => 'PL-TEST-'.fake()->unique()->numerify('######'),
            'applicant_id' => $host->id, 'status' => 'submitted', 'submitted_at' => now(),
        ]);
        $application->events()->create(['actor_id' => $host->id, 'to_status' => 'submitted', 'public_message' => 'Application submitted.']);
        return $application;
    }

    public function test_submitted_request_appears_on_admin_overview_and_review_queue(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($host)->post(route('applications.store'), $this->completeSite())->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();

        // Saving a draft is private to its applicant; the admin queue starts at submission.
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('newRequestCount', 0)->assertDontSee($application->reference);
        $this->actingAs($host)->post(route('applications.submit', $application))
            ->assertRedirect(route('applications.show', $application));

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('newRequestCount', 1)->assertViewHas('openRequestCount', 1)
            ->assertSee($application->reference)->assertSee('Banani Office')
            ->assertSee(route('placement.show', $application));
        $this->get(route('placement.index', ['status' => 'submitted']))->assertOk()
            ->assertSee($application->reference);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);

        $this->post(route('placement.review', $application), ['action' => 'start'])->assertRedirect();
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('newRequestCount', 0)->assertViewHas('openRequestCount', 1);
    }

    public function test_complete_form_can_submit_in_one_step_while_incomplete_form_stays_unsent(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($host)->post(route('applications.store'), [
            'venue_name' => 'Incomplete site', 'intent' => 'submit',
        ])->assertSessionHasErrors('address');
        $this->assertDatabaseCount('machine_placement_applications', 0);

        $this->post(route('applications.store'), $this->completeSite() + ['intent' => 'submit'])
            ->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();
        $this->assertSame('submitted', $application->status);
        $this->assertNotNull($application->submitted_at);
        $this->assertSame(2, $application->events()->count());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
        $this->actingAs($admin)->get(route('dashboard'))->assertViewHas('newRequestCount', 1);
    }

    public function test_editing_a_draft_can_submit_the_updated_details_in_one_step(): void
    {
        $host = User::factory()->create(['role' => 'user']);
        $this->actingAs($host)->post(route('applications.store'), ['venue_name' => 'First draft'])->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();

        $this->patch(route('applications.update', $application), $this->completeSite() + ['intent' => 'submit'])
            ->assertRedirect(route('applications.show', $application));
        $this->assertSame('submitted', $application->fresh()->status);
        $this->assertSame('Banani Office', $application->fresh()->venue_name);
        $this->assertSame(2, $application->events()->count());
    }

    public function test_public_registration_creates_a_site_host_and_older_customers_can_open_applications(): void
    {
        $this->post('/register', ['name' => 'New Host', 'email' => 'host@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', ['email' => 'host@example.com', 'role' => 'site_host']);
        $this->get(route('dashboard'))->assertRedirect(route('applications.index'));
        $this->get(route('applications.index'))->assertOk()->assertSee('Request a machine');
        $this->get(route('fleet.index'))->assertForbidden();

        $legacy = User::factory()->create(['role' => 'user']);
        $this->actingAs($legacy)->get(route('applications.index'))->assertOk()->assertSee('Request a machine');
        $this->get(route('dashboard'))->assertOk()->assertSee('Request a machine');
        $this->assertSame('user', $legacy->fresh()->role);
    }

    public function test_host_can_save_a_draft_then_submit_only_complete_site_details(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $this->actingAs($host)->post(route('applications.store'), ['venue_name' => 'Banani Office'])->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();
        $this->assertSame('draft', $application->status);
        $this->actingAs($host)->post(route('applications.submit', $application))->assertSessionHasErrors();
        $this->actingAs($host)->patch(route('applications.update', $application), $this->completeSite())->assertRedirect();
        $this->actingAs($host)->post(route('applications.submit', $application))->assertRedirect(route('applications.show', $application));
        $this->assertSame('submitted', $application->fresh()->status);
        $this->assertSame(0, VendingMachine::count());
        $this->actingAs($host)->get(route('applications.show', $application))->assertOk()->assertSee('Application submitted to Vendigo.');
        $this->actingAs($host)->get(route('applications.edit', $application))->assertForbidden();
    }

    public function test_unverified_host_can_submit_when_site_details_are_complete(): void
    {
        $host = User::factory()->unverified()->create(['role' => 'site_host']);
        $this->actingAs($host)->post(route('applications.store'), $this->completeSite())->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();
        $this->actingAs($host)->post(route('applications.submit', $application))->assertRedirect(route('applications.show', $application));
        $this->assertSame('submitted', $application->fresh()->status);
        $this->assertNull($host->fresh()->email_verified_at);
    }

    public function test_older_unverified_customer_can_apply_without_gaining_staff_access(): void
    {
        $customer = User::factory()->unverified()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $this->actingAs($customer)->get(route('applications.create'))->assertOk();
        $this->post(route('applications.store'), $this->completeSite())->assertRedirect();
        $application = MachinePlacementApplication::firstOrFail();
        $this->assertSame($customer->id, $application->applicant_id);
        $this->post(route('applications.submit', $application))->assertRedirect(route('applications.show', $application));
        $this->assertSame('submitted', $application->fresh()->status);
        $this->get(route('applications.index'))->assertOk()->assertSee($application->reference);
        $this->get(route('placement.index'))->assertForbidden();
        $this->assertSame('user', $customer->fresh()->role);

        $this->actingAs($other)->get(route('applications.show', $application))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'replenisher']))
            ->get(route('applications.create'))->assertForbidden();
    }

    public function test_applicant_cannot_read_another_application_or_staff_notes(): void
    {
        $owner = User::factory()->create(['role' => 'site_host']);
        $other = User::factory()->create(['role' => 'site_host']);
        $application = $this->submittedApplication($owner);
        $application->events()->create(['actor_id' => $owner->id, 'from_status' => 'submitted', 'to_status' => 'under_review', 'public_message' => 'Review started.', 'internal_note' => 'Confidential assessment']);

        $this->actingAs($other)->get(route('applications.show', $application))->assertForbidden();
        $this->actingAs($other)->post(route('applications.withdraw', $application))->assertForbidden();
        $this->actingAs($owner)->get(route('applications.show', $application))->assertOk()->assertDontSee('Confidential assessment');
        $this->actingAs($owner)->get(route('placement.index'))->assertForbidden();
    }

    public function test_operator_review_admin_decision_installation_and_activation_are_separate(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $application = $this->submittedApplication($host);

        $this->actingAs($operator)->get(route('placement.show', $application))->assertOk()->assertSee('Proposed site');
        $this->actingAs($operator)->post(route('placement.review', $application), ['action' => 'start', 'internal_note' => 'Good access'])->assertRedirect();
        $this->actingAs($operator)->post(route('placement.decision', $application), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->post(route('placement.decision', $application), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($admin)->post(route('placement.schedule', $application), ['installation_at' => now()->addDay()->format('Y-m-d H:i:s')])->assertRedirect();
        $this->assertSame('installation_scheduled', $application->fresh()->status);
        $product = Product::factory()->create();

        $this->actingAs($admin)->post(route('machines.store'), [
            'placement_application_id' => $application->id, 'code' => 'VM-PLACE-01',
            'name' => 'Banani Machine', 'location' => 'Road 11, Banani',
            'stocks' => [$product->id => ['quantity' => 12, 'capacity' => 20]],
        ])->assertRedirect();
        $machine = VendingMachine::where('code', 'VM-PLACE-01')->firstOrFail();
        $this->assertFalse($machine->is_active);
        $this->assertSame($machine->id, $application->fresh()->vending_machine_id);
        $this->assertSame('installed', $application->fresh()->status);
        $this->actingAs($admin)->post(route('machines.store'), [
            'placement_application_id' => $application->id, 'code' => 'VM-PLACE-02',
            'name' => 'Duplicate', 'location' => 'Road 11, Banani',
        ])->assertStatus(409);
        $this->assertSame(1, VendingMachine::count());
        $this->actingAs($operator)->post(route('machines.activate', $machine), ['activation_confirmed' => '1'])->assertForbidden();
        $this->actingAs($admin)->post(route('machines.activate', $machine), ['activation_confirmed' => '1'])->assertRedirect();
        $this->assertTrue($machine->fresh()->is_active);
    }

    public function test_rejection_needs_a_reason_and_invalid_status_changes_are_blocked(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $admin = User::factory()->create(['role' => 'admin']);
        $application = $this->submittedApplication($host);
        $this->actingAs($admin)->post(route('placement.decision', $application), ['decision' => 'rejected'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('placement.decision', $application), ['decision' => 'approved'])->assertStatus(409);
        $this->actingAs($admin)->post(route('placement.review', $application), ['action' => 'start'])->assertRedirect();
        $this->actingAs($admin)->post(route('placement.decision', $application), ['decision' => 'rejected', 'reason' => 'The proposed site has no safe access.'])->assertRedirect();
        $this->assertSame('rejected', $application->fresh()->status);
        $this->actingAs($host)->get(route('applications.show', $application))->assertSee('The proposed site has no safe access.');
        $this->actingAs($host)->post(route('applications.withdraw', $application))->assertForbidden();
    }

    public function test_staff_queue_search_and_date_filters_exclude_drafts(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $operator = User::factory()->create(['role' => 'operator']);
        $submitted = $this->submittedApplication($host);
        MachinePlacementApplication::create(['reference' => 'PL-DRAFT', 'applicant_id' => $host->id, 'status' => 'draft', 'venue_name' => 'Hidden Site']);

        $this->actingAs($operator)->get(route('placement.index', ['q' => 'Banani', 'city' => 'Dhaka', 'status' => 'submitted', 'submitted_from' => now()->subDay()->format('Y-m-d')]))
            ->assertOk()->assertSee($submitted->reference)->assertDontSee('Hidden Site');
        $this->actingAs($operator)->get(route('placement.index', ['submitted_to' => now()->subDay()->format('Y-m-d')]))
            ->assertOk()->assertDontSee($submitted->reference);
    }

    public function test_operator_assessment_queue_differs_from_admin_placement_queue(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $newSite = $this->submittedApplication($host);
        $installingSite = $this->submittedApplication($host);
        $installingSite->update(['status' => 'installation_scheduled', 'installation_at' => now()->addDay()]);

        // The operator's badge and default list count only sites that still need field assessment.
        $this->actingAs($operator)->get(route('placement.index'))->assertOk()
            ->assertSee('Site assessments')->assertSee('Need assessment')
            ->assertSee($newSite->reference)->assertDontSee($installingSite->reference);
        $this->get(route('placement.index', ['status' => 'all']))->assertOk()
            ->assertSee($installingSite->reference)->assertSee('View outcome');
        $this->get(route('placement.show', $installingSite))->assertOk()
            ->assertSee('Installation planning is handled by the admin.')
            ->assertDontSee('Install and configure machine');

        $this->actingAs($admin)->get(route('placement.index'))->assertOk()
            ->assertSee('Placement requests')->assertSee('Installation pipeline')
            ->assertSee($newSite->reference)->assertSee($installingSite->reference);
        $this->get(route('placement.show', $installingSite))->assertOk()
            ->assertSee('Install and configure machine');
    }

    public function test_visit_schedule_uses_bangladesh_time_and_activation_requires_stock(): void
    {
        $host = User::factory()->create(['role' => 'site_host']);
        $admin = User::factory()->create(['role' => 'admin']);
        $application = $this->submittedApplication($host);
        $this->actingAs($admin)->post(route('placement.review', $application), ['action' => 'start'])->assertRedirect();
        $localTime = now('Asia/Dhaka')->addDays(2)->format('Y-m-d\TH:i');
        $this->actingAs($admin)->post(route('placement.review', $application), ['action' => 'schedule_visit', 'site_visit_at' => $localTime])->assertRedirect();
        $this->assertSame('site_visit_scheduled', $application->fresh()->status);
        $this->assertSame($localTime, $application->fresh()->site_visit_at->timezone('Asia/Dhaka')->format('Y-m-d\TH:i'));
        $this->actingAs($admin)->post(route('placement.decision', $application), ['decision' => 'approved'])->assertRedirect();
        $this->actingAs($admin)->post(route('placement.schedule', $application), ['installation_at' => now('Asia/Dhaka')->addDays(3)->format('Y-m-d\TH:i')])->assertRedirect();
        $this->actingAs($admin)->post(route('machines.store'), [
            'placement_application_id' => $application->id, 'code' => 'VM-EMPTY', 'name' => 'Empty install', 'location' => 'Banani',
        ])->assertRedirect();
        $machine = VendingMachine::where('code', 'VM-EMPTY')->firstOrFail();
        $this->actingAs($admin)->post(route('machines.activate', $machine), ['activation_confirmed' => '1'])->assertStatus(409);
        $this->assertFalse($machine->fresh()->is_active);
    }
}

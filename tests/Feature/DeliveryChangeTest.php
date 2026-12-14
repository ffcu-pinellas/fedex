<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DeliveryChangeRequest;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\DeliveryChangeService;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * C1 — delivery changes: customer options/availability/fees/summary,
 * request creation, admin review (approve with editable fee / decline),
 * application to the shipment + tracking event + audit, settings panel.
 */
class DeliveryChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::flushCache();
        app(PermissionService::class)->seedCatalogue();
        app(PermissionService::class)->flush();
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    private function shipmentFor(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $owner->id,
            'status' => 'in_transit',
            'sender_name' => 'Sender',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Recipient',
            'recipient_city' => 'Dallas',
            'recipient_state' => 'TX',
            'estimated_delivery_at' => now()->addDays(2),
        ], $overrides));
    }

    private function location(array $overrides = []): Location
    {
        return Location::create(array_merge([
            'code' => 'MEM',
            'name' => 'Memphis World Hub',
            'type' => 'hub',
            'address' => '1 FedEx Way',
            'city' => 'Memphis',
            'state' => 'TN',
            'postal_code' => '38118',
            'country' => 'US',
            'hours' => 'Mon-Fri 8:00 AM - 8:00 PM',
            'is_active' => true,
        ], $overrides));
    }

    private function submit(User $customer, Shipment $shipment, array $data)
    {
        return $this->actingAs($customer)->post(route('user.shipments.delivery-change.store', $shipment), $data);
    }

    // ------------------------------------------------------------------
    // Customer UI: options, availability, fees, live summary
    // ------------------------------------------------------------------

    public function test_shipment_page_shows_all_delivery_options_plan_and_fees(): void
    {
        Setting::setValue('delivery_change_fee', '4.50', 'string', 'delivery');
        Setting::setValue('delivery_change_fees', json_encode(['hold_location' => 10.00]), 'string', 'delivery');
        Setting::flushCache();

        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['status' => 'in_transit']);

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Request a delivery change')
            ->assertSee('Your delivery plan')
            ->assertSee('Reschedule delivery')
            ->assertSee('Hold at a FedEx location')
            ->assertSee('Hold until a date')
            ->assertSee('Leave with a neighbour')
            ->assertSee('Leave in a safe place')
            ->assertSee('Release signature')
            ->assertSee('Live summary')
            ->assertSee('$4.50')
            ->assertSee('$10.00')
            ->assertSee('Available until the package goes out for delivery.')
            ->assertSee(route('user.shipments.delivery-change.store', $shipment), false)
            ->assertSee('data-dc-form', false);
    }

    public function test_hold_and_reschedule_become_unavailable_out_for_delivery_while_delivery_options_remain(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['status' => 'out_for_delivery']);

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Not available — this package is out for delivery, so it can no longer be held or rescheduled.')
            ->assertSee('Available until the package is delivered.')
            ->assertDontSee('Available until the package goes out for delivery.');

        // Out for delivery: reschedule rejected, but neighbour is accepted.
        $this->submit($customer, $shipment, ['type' => 'reschedule', 'reschedule_date' => Carbon::today()->addDays(2)->toDateString()])
            ->assertSessionHasErrors('delivery_change');
        $this->assertSame(0, DeliveryChangeRequest::count());

        $this->submit($customer, $shipment, ['type' => 'neighbour', 'neighbour_name' => 'Sam Nextdoor', 'neighbour_address' => '14 Oak St'])
            ->assertRedirect(route('user.shipments.show', $shipment));
        $this->assertSame(1, DeliveryChangeRequest::count());
    }

    public function test_closed_shipments_show_closed_notice_and_reject_requests(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();

        foreach (['delivered', 'cancelled', 'returned'] as $status) {
            $shipment = $this->shipmentFor($customer, ['status' => $status]);
            $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
                ->assertOk()
                ->assertSee('delivery changes and new hold requests are no longer available')
                ->assertDontSee(route('user.shipments.delivery-change.store', $shipment), false);

            $this->submit($customer, $shipment, ['type' => 'safe_place', 'safe_place' => 'Porch'])
                ->assertSessionHasErrors('delivery_change');
        }
        $this->assertSame(0, DeliveryChangeRequest::count());

        // Applying an old pending request to an already delivered shipment is refused.
        $delivered = $this->shipmentFor($customer, ['status' => 'delivered']);
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $delivered->id, 'user_id' => $customer->id, 'type' => 'reschedule',
            'requested_for' => Carbon::today()->addDays(3)->toDateString(), 'fee' => 0, 'status' => 'pending',
        ]);
        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req))
            ->assertSessionHasErrors('delivery_change');
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_remote_signature_is_already_released_when_remote_sign_is_true(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['remote_sign' => true]);

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Already active — a signature release is on file for this package.');

        $this->submit($customer, $shipment, ['type' => 'release_signature'])
            ->assertSessionHasErrors('delivery_change');
    }

    public function test_disabled_options_and_master_switch_are_respected(): void
    {
        Setting::setValue('delivery_change_options', 'reschedule,neighbour', 'string', 'delivery');
        Setting::flushCache();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Not offered right now — our team has turned this option off.');

        $this->submit($customer, $shipment, ['type' => 'release_signature'])
            ->assertSessionHasErrors('delivery_change');

        Setting::setValue('delivery_changes_enabled', '0', 'bool', 'delivery');
        Setting::flushCache();
        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Online delivery changes are turned off right now.')
            ->assertDontSee(route('user.shipments.delivery-change.store', $shipment), false);
        $this->submit($customer, $shipment, ['type' => 'reschedule', 'reschedule_date' => Carbon::today()->addDays(2)->toDateString()])
            ->assertSessionHasErrors('delivery_change');
    }

    // ------------------------------------------------------------------
    // Submit: reschedule + hold requests, confirmation, timeline
    // ------------------------------------------------------------------

    public function test_customer_submits_reschedule_and_sees_plan_card_and_timeline(): void
    {
        Setting::setValue('delivery_change_fee', '2.50', 'string', 'delivery');
        Setting::flushCache();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);
        $date = Carbon::today()->addDays(4)->toDateString();

        $response = $this->submit($customer, $shipment, [
            'type' => 'reschedule',
            'reschedule_date' => $date,
            'note' => 'Please deliver after 3pm',
        ]);
        $response->assertRedirect(route('user.shipments.show', $shipment));
        $response->assertSessionHas('success');
        $response->assertSessionHas('delivery_plan_id');

        $req = DeliveryChangeRequest::firstOrFail();
        $this->assertSame($shipment->id, $req->shipment_id);
        $this->assertSame($customer->id, $req->user_id);
        $this->assertSame('reschedule', $req->type);
        $this->assertSame('pending', $req->status);
        $this->assertSame($date, $req->requested_for->toDateString());
        $this->assertSame('Please deliver after 3pm', $req->note);
        $this->assertEquals(2.50, (float) $req->fee);
        $this->assertNotNull($req->created_at);
        // Nothing applied yet while pending.
        $this->assertNotSame($date, $shipment->fresh()->estimated_delivery_at->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery_change.requested', 'subject_id' => $req->id]);

        // Plan card + pending timeline + confirmation on the shipment page.
        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Your delivery plan')
            ->assertSee('Pending approval')
            ->assertSee('Request received — waiting for approval.')
            ->assertSee('Reschedule delivery to ' . Carbon::parse($date)->format('M j, Y'))
            ->assertSee('$2.50')
            ->assertSee('Under review')
            ->assertSee('Waiting for our team')
            ->assertSee('Please deliver after 3pm');
    }

    public function test_customer_submits_hold_at_location_request(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);
        $loc = $this->location();

        $this->submit($customer, $shipment, [
            'type' => 'hold_location',
            'hold_location_id' => $loc->id,
            'note' => 'I will collect on Saturday',
        ])->assertRedirect(route('user.shipments.show', $shipment));

        $req = DeliveryChangeRequest::firstOrFail();
        $this->assertSame('hold_location', $req->type);
        $this->assertSame($loc->id, $req->location_id);
        // Pending: the shipment is not on hold yet.
        $this->assertSame('in_transit', $shipment->fresh()->status);
        $this->assertNull($shipment->fresh()->hold_location_id);

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Hold at Memphis World Hub — Memphis, TN');
    }

    public function test_hold_until_request_stores_date_and_optional_location(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);
        $loc = $this->location();
        $date = Carbon::today()->addDays(6)->toDateString();

        $this->submit($customer, $shipment, [
            'type' => 'hold_until',
            'hold_until_date' => $date,
            'hold_until_location_id' => $loc->id,
        ])->assertRedirect(route('user.shipments.show', $shipment));

        $req = DeliveryChangeRequest::firstOrFail();
        $this->assertSame('hold_until', $req->type);
        $this->assertSame($date, $req->requested_for->toDateString());
        $this->assertSame($loc->id, $req->location_id);
    }

    public function test_submit_validation_rejects_bad_dates_and_missing_fields(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);

        // Reschedule in the past / today.
        $this->submit($customer, $shipment, ['type' => 'reschedule', 'reschedule_date' => Carbon::today()->toDateString()])
            ->assertSessionHasErrors('delivery_change');
        // Hold until too soon.
        $this->submit($customer, $shipment, ['type' => 'hold_until', 'hold_until_date' => Carbon::today()->toDateString()])
            ->assertSessionHasErrors('delivery_change');
        // Neighbour missing name/address.
        $this->submit($customer, $shipment, ['type' => 'neighbour', 'neighbour_name' => '', 'neighbour_address' => ''])
            ->assertSessionHasErrors('delivery_change');
        // Safe place missing.
        $this->submit($customer, $shipment, ['type' => 'safe_place', 'safe_place' => '   '])
            ->assertSessionHasErrors('delivery_change');
        // Hold location missing / inactive.
        $this->submit($customer, $shipment, ['type' => 'hold_location', 'hold_location_id' => 9999])
            ->assertSessionHasErrors('delivery_change');
        $inactive = $this->location(['code' => 'OLD', 'name' => 'Closed Station', 'is_active' => false]);
        $this->submit($customer, $shipment, ['type' => 'hold_location', 'hold_location_id' => $inactive->id])
            ->assertSessionHasErrors('delivery_change');
        // Unknown type.
        $this->submit($customer, $shipment, ['type' => 'teleport'])
            ->assertSessionHasErrors('delivery_change');

        $this->assertSame(0, DeliveryChangeRequest::count());
    }

    public function test_another_customer_cannot_submit_a_change_for_someone_elses_shipment(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $shipment = $this->shipmentFor($owner);

        $this->actingAs($other)->post(route('user.shipments.delivery-change.store', $shipment), [
            'type' => 'release_signature',
        ])->assertForbidden();
        $this->assertSame(0, DeliveryChangeRequest::count());
    }

    public function test_auto_approve_setting_applies_the_change_immediately(): void
    {
        Setting::setValue('delivery_changes_require_approval', '0', 'bool', 'delivery');
        Setting::flushCache();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);
        $loc = $this->location();

        $response = $this->submit($customer, $shipment, ['type' => 'hold_location', 'hold_location_id' => $loc->id]);
        $response->assertRedirect(route('user.shipments.show', $shipment));
        $response->assertSessionHas('success', __('delivery.flash.auto_approved'));

        $req = DeliveryChangeRequest::firstOrFail();
        $this->assertSame('approved', $req->status);
        $this->assertNotNull($req->applied_at);
        $shipment->refresh();
        $this->assertSame('on_hold', $shipment->status);
        $this->assertSame($loc->id, $shipment->hold_location_id);
        $this->assertSame('Customer hold request', $shipment->hold_reason);
        $this->assertDatabaseHas('tracking_events', ['shipment_id' => $shipment->id, 'type' => 'delivery_change']);
    }

    // ------------------------------------------------------------------
    // Admin queue: access, filters, search
    // ------------------------------------------------------------------

    public function test_admin_queue_is_guarded_and_supports_tabs_search_and_type_filter(): void
    {
        // Digit-free e-mail so a numeric request-ID search cannot match the customer by accident.
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true, 'email' => 'queue.customer@example.com']);
        $admin = $this->admin();
        $officer = $this->admin('officer');
        $superAdmin = $this->admin('super_admin');
        // Fixed, distinctive tracking numbers so numeric ID searches do not
        // accidentally substring-match the other shipment's tracking number.
        $shipA = $this->shipmentFor($customer, ['tracking_number' => '900000000011']);
        $shipB = $this->shipmentFor($customer, ['tracking_number' => '900000000022']);

        $pending = DeliveryChangeRequest::create([
            'shipment_id' => $shipA->id, 'user_id' => $customer->id, 'type' => 'reschedule',
            'requested_for' => Carbon::today()->addDays(3)->toDateString(), 'fee' => 0, 'status' => 'pending',
        ]);
        $approved = DeliveryChangeRequest::create([
            'shipment_id' => $shipB->id, 'user_id' => $customer->id, 'type' => 'release_signature',
            'fee' => 5, 'status' => 'approved', 'applied_at' => now(),
        ]);

        // Customer forbidden; admin, officer and super_admin allowed.
        $this->actingAs($customer)->get(route('admin.delivery-changes.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.delivery-changes.index'))->assertOk()->assertSee('Delivery changes');
        $this->actingAs($officer)->get(route('admin.delivery-changes.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.delivery-changes.index'))->assertOk();

        // Default tab = pending only.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index'))
            ->assertOk()
            ->assertSee($shipA->tracking_number)
            ->assertSee('Reschedule delivery')
            ->assertDontSee($shipB->tracking_number);

        // Approved tab.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee($shipB->tracking_number)
            ->assertDontSee($shipA->tracking_number);

        // All tab shows both.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee($shipA->tracking_number)
            ->assertSee($shipB->tracking_number);

        // Search by tracking number / customer e-mail / request id.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'all', 'q' => $shipA->tracking_number]))
            ->assertOk()->assertSee($shipA->tracking_number)->assertDontSee($shipB->tracking_number);
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'all', 'q' => $customer->email]))
            ->assertOk()->assertSee($shipA->tracking_number)->assertSee($shipB->tracking_number);
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'all', 'q' => (string) $approved->id]))
            ->assertOk()->assertSee($shipB->tracking_number)->assertDontSee($shipA->tracking_number);

        // Type filter.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index', ['status' => 'all', 'type' => 'release_signature']))
            ->assertOk()->assertSee($shipB->tracking_number)->assertDontSee($shipA->tracking_number);

        // Detail page.
        $this->actingAs($admin)->get(route('admin.delivery-changes.show', $pending))
            ->assertOk()->assertSee('Request details')->assertSee($shipA->tracking_number);
    }

    // ------------------------------------------------------------------
    // Admin approve: each option applies correctly + event + audit
    // ------------------------------------------------------------------

    public function test_approving_reschedule_updates_eta_event_and_audit_and_allows_fee_edit(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['estimated_delivery_at' => Carbon::parse('2026-12-16 15:00:00')]);
        $date = '2026-12-20';
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'reschedule',
            'requested_for' => $date, 'fee' => 0, 'status' => 'pending', 'note' => 'Afternoon preferred',
        ]);

        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req), [
            'fee' => '7.25',
            'admin_note' => 'Approved by ops',
        ])->assertSessionHas('success');

        $req->refresh();
        $this->assertSame('approved', $req->status);
        $this->assertEquals(7.25, (float) $req->fee);
        $this->assertSame($admin->id, $req->reviewed_by);
        $this->assertNotNull($req->reviewed_at);
        $this->assertNotNull($req->applied_at);
        $this->assertSame('Approved by ops', $req->admin_note);

        $shipment->refresh();
        $this->assertSame($date, $shipment->estimated_delivery_at->toDateString());
        $this->assertSame('15:00', $shipment->estimated_delivery_at->format('H:i')); // existing time-of-day kept
        $this->assertSame('in_transit', $shipment->status);

        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->firstOrFail();
        $this->assertStringContainsString('Delivery change approved:', $event->remark_visible);
        $this->assertStringContainsString('Reschedule delivery to Dec 20, 2026', $event->remark_visible);
        $this->assertSame('Customer request', $event->city);
        $this->assertSame($admin->id, $event->scanned_by);

        $audit = AuditLog::where('action', 'delivery_change.approved')->where('subject_id', $req->id)->firstOrFail();
        $details = $audit->detailsArray();
        $this->assertSame('admin', $details['actor']);
        $this->assertSame($shipment->tracking_number, $details['tracking_number']);
        $this->assertSame(7.25, (float) $details['fee']);
        $this->assertSame('2026-12-20', Carbon::parse($details['new']['estimated_delivery_at'])->toDateString());

        // Re-applying is a safe no-op (idempotent).
        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req))->assertSessionHas('success');
        $this->assertSame(1, TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->count());

        // Customer notification + shipment page reflect the approval.
        $this->assertDatabaseHas('notifications', ['user_id' => $customer->id, 'type' => 'delivery_change', 'shipment_id' => $shipment->id]);
        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Approved')
            ->assertSee('Approved and applied to this shipment.')
            ->assertSee('Approved by ops');
    }

    public function test_approving_hold_at_location_moves_shipment_on_hold_with_event_at_location(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer);
        $loc = $this->location();
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'hold_location',
            'location_id' => $loc->id, 'fee' => 0, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req), ['fee' => '0'])->assertSessionHas('success');

        $shipment->refresh();
        $this->assertSame('on_hold', $shipment->status);
        $this->assertSame($loc->id, $shipment->hold_location_id);
        $this->assertSame('Customer hold request', $shipment->hold_reason);

        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->firstOrFail();
        $this->assertStringContainsString('Delivery change approved: Hold at Memphis World Hub', $event->remark_visible);
        $this->assertSame($loc->id, $event->location_id);
        $this->assertSame('Memphis', $event->city);
        $this->assertSame('TN', $event->state);
        $this->assertSame('MEM', $event->facility_code);

        // User plan card shows the hold and pickup hours.
        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Memphis World Hub')
            ->assertSee('Mon-Fri 8:00 AM - 8:00 PM');
    }

    public function test_approving_hold_until_sets_hold_reason_and_estimated_date(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['estimated_delivery_at' => Carbon::parse('2026-12-15 11:00:00')]);
        $date = '2026-12-22';
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'hold_until',
            'requested_for' => $date, 'fee' => 0, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req))->assertSessionHas('success');

        $shipment->refresh();
        $this->assertSame('Customer hold request', $shipment->hold_reason);
        $this->assertSame($date, $shipment->estimated_delivery_at->toDateString());
        $this->assertSame('11:00', $shipment->estimated_delivery_at->format('H:i'));
        $this->assertSame('on_hold', $shipment->status);
    }

    public function test_approving_neighbour_and_safe_place_appends_delivery_instructions(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['delivery_instructions' => 'Ring the bell twice.']);

        $neighbour = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'neighbour',
            'neighbour_name' => 'Sam Nextdoor', 'neighbour_address' => '14 Oak St', 'fee' => 0, 'status' => 'pending',
        ]);
        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $neighbour))->assertSessionHas('success');
        $shipment->refresh();
        $this->assertStringContainsString('Ring the bell twice.', $shipment->delivery_instructions);
        $this->assertStringContainsString('Leave with neighbour: Sam Nextdoor (14 Oak St).', $shipment->delivery_instructions);

        $safe = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'safe_place',
            'safe_place' => 'Behind the plant pot', 'fee' => 0, 'status' => 'pending',
        ]);
        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $safe))->assertSessionHas('success');
        $shipment->refresh();
        $this->assertStringContainsString('Leave in a safe place: Behind the plant pot', $shipment->delivery_instructions);
        $this->assertStringContainsString('Leave with neighbour: Sam Nextdoor', $shipment->delivery_instructions);
        $this->assertDatabaseHas('tracking_events', ['shipment_id' => $shipment->id, 'type' => 'delivery_change']);
    }

    public function test_approving_release_signature_sets_remote_sign(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['remote_sign' => false]);
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'release_signature',
            'fee' => 0, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req))->assertSessionHas('success');
        $this->assertTrue($shipment->fresh()->remote_sign);
        $event = TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->firstOrFail();
        $this->assertStringContainsString('Release signature', $event->remark_visible);
    }

    // ------------------------------------------------------------------
    // Decline
    // ------------------------------------------------------------------

    public function test_declining_with_note_leaves_shipment_untouched_and_blocks_later_approval(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer, ['estimated_delivery_at' => Carbon::parse('2026-12-16 09:00:00')]);
        $eta = $shipment->estimated_delivery_at->toDateTimeString();
        $date = '2026-12-28';
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'reschedule',
            'requested_for' => $date, 'fee' => 0, 'status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('admin.delivery-changes.decline', $req), [
            'admin_note' => 'Package is already out for delivery',
        ])->assertSessionHas('success');

        $req->refresh();
        $this->assertSame('declined', $req->status);
        $this->assertSame('Package is already out for delivery', $req->admin_note);
        $this->assertSame($admin->id, $req->reviewed_by);
        $this->assertNotNull($req->reviewed_at);
        $this->assertNull($req->applied_at);
        $this->assertSame($eta, $shipment->fresh()->estimated_delivery_at->toDateTimeString());
        $this->assertSame(0, TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery_change.declined', 'subject_id' => $req->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $customer->id, 'type' => 'delivery_change']);

        // Approving a declined request is refused and does not touch the shipment.
        $this->actingAs($admin)->post(route('admin.delivery-changes.approve', $req))
            ->assertSessionHasErrors('delivery_change');
        $this->assertSame('declined', $req->fresh()->status);
        $this->assertSame($eta, $shipment->fresh()->estimated_delivery_at->toDateTimeString());
        $this->assertSame(0, TrackingEvent::where('shipment_id', $shipment->id)->where('type', 'delivery_change')->count());

        $this->actingAs($customer)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Declined')
            ->assertSee('Package is already out for delivery');
    }

    // ------------------------------------------------------------------
    // Settings panel
    // ------------------------------------------------------------------

    public function test_settings_panel_saves_fees_options_approval_cutoff_and_hold_instructions(): void
    {
        $admin = $this->admin();
        $officer = $this->admin('officer');

        $this->actingAs($officer)->post(route('admin.delivery-changes.settings'), ['fee' => '1'])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.delivery-changes.settings'), [
            'enabled' => '1',
            'require_approval' => '0',
            'options' => ['reschedule', 'neighbour', 'hold_location'],
            'fee' => '3.50',
            'fees' => ['hold_location' => '12.00', 'neighbour' => ''],
            'cutoff_note' => 'Cut-off is 2:00 PM the day before delivery.',
            'hold_instructions' => 'Bring photo ID and your tracking number.',
            'hold_days' => '5',
        ])->assertSessionHas('success');

        $this->assertSame('1', (string) Setting::getValue('delivery_changes_enabled'));
        $this->assertSame('0', (string) Setting::getValue('delivery_changes_require_approval'));
        $this->assertSame('reschedule,hold_location,neighbour', Setting::getValue('delivery_change_options'));
        $this->assertSame('3.50', Setting::getValue('delivery_change_fee'));
        $this->assertEquals(['hold_location' => 12.0], json_decode(Setting::getValue('delivery_change_fees'), true));
        $this->assertSame('Cut-off is 2:00 PM the day before delivery.', Setting::getValue('delivery_change_cutoff_note'));
        $this->assertSame('Bring photo ID and your tracking number.', Setting::getValue('delivery_change_hold_instructions'));
        $this->assertSame('5', (string) Setting::getValue('delivery_change_hold_days'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery_change.settings_updated']);

        $svc = app(DeliveryChangeService::class);
        $this->assertFalse($svc->requiresApproval());
        $this->assertSame(3.50, $svc->feeFor('reschedule'));
        $this->assertSame(12.00, $svc->feeFor('hold_location'));
        $this->assertSame(3.50, $svc->feeFor('release_signature'));
        $this->assertSame(5, $svc->holdDays());
        $this->assertEqualsCanonicalizing(['reschedule', 'neighbour', 'hold_location'], $svc->enabledOptions());

        // Settings panel renders on the admin page for admins, but not for officers.
        $this->actingAs($admin)->get(route('admin.delivery-changes.index'))
            ->assertOk()
            ->assertSee('Delivery change settings')
            ->assertSee('Cut-off is 2:00 PM the day before delivery.')
            ->assertSee('Bring photo ID and your tracking number.');
        $this->actingAs($officer)->get(route('admin.delivery-changes.index'))
            ->assertOk()
            ->assertDontSee('Delivery change settings');
    }

    // ------------------------------------------------------------------
    // Service contract used by Telegram (apply/decline + aliases)
    // ------------------------------------------------------------------

    public function test_service_apply_and_decline_contract_accepts_type_aliases_and_non_web_actors(): void
    {
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);
        $svc = app(DeliveryChangeService::class);

        $this->assertSame('neighbour', DeliveryChangeRequest::normalizeType('leave_with_neighbour'));
        $this->assertSame('safe_place', DeliveryChangeRequest::normalizeType('leave_safe_place'));
        $this->assertSame('hold_location', DeliveryChangeRequest::normalizeType('hold_at_location'));

        // Telegram-style request created directly (with an alias type), then applied via the service.
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'leave_with_neighbour',
            'neighbour_name' => 'Alex Neighbour', 'neighbour_address' => '2 Elm Road', 'fee' => 0, 'status' => 'pending',
        ]);
        $svc->apply($req, 'telegram');
        $this->assertSame('approved', $req->fresh()->status);
        $this->assertNotNull($req->fresh()->applied_at);
        $this->assertStringContainsString('Leave with neighbour: Alex Neighbour (2 Elm Road).', $shipment->fresh()->delivery_instructions);
        $audit = AuditLog::where('action', 'delivery_change.approved')->where('subject_id', $req->id)->firstOrFail();
        $this->assertSame('telegram', $audit->detailsArray()['actor']);
        $this->assertNull($req->fresh()->reviewed_by); // no authenticated staff user in the Telegram path

        // Declining via the service with a note.
        $req2 = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'release_signature',
            'fee' => 0, 'status' => 'pending',
        ]);
        $svc->decline($req2, 'telegram', 'Not eligible for signature release');
        $req2->refresh();
        $this->assertSame('declined', $req2->status);
        $this->assertSame('Not eligible for signature release', $req2->admin_note);
        $this->assertSame('telegram', AuditLog::where('action', 'delivery_change.declined')->where('subject_id', $req2->id)->firstOrFail()->detailsArray()['actor']);

        // Declining an applied request is refused.
        $this->expectException(\RuntimeException::class);
        $svc->decline($req, 'telegram');
    }

    public function test_admin_shipment_page_lists_delivery_changes_and_links_to_queue(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($customer);
        $req = DeliveryChangeRequest::create([
            'shipment_id' => $shipment->id, 'user_id' => $customer->id, 'type' => 'safe_place',
            'safe_place' => 'Side porch bench', 'fee' => 2.5, 'status' => 'pending', 'note' => 'Leave by the bench',
        ]);

        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Delivery changes')
            ->assertSee('Leave in a safe place: Side porch bench')
            ->assertSee('Leave by the bench')
            ->assertSee(route('admin.delivery-changes.show', $req), false)
            ->assertSee(e(route('admin.delivery-changes.index', ['q' => $shipment->tracking_number, 'status' => 'all'])), false)
            ->assertSee('1 pending');
    }
}

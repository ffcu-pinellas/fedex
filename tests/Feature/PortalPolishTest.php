<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentTemplate;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\NotifyService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Portal polish slice: admin approvals inbox (1.7), Customer 360 (1.2),
 * proof-of-delivery downloads (2.3) and the notification preference matrix (2.1).
 */
class PortalPolishTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG so mime sniffing sees a real image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z4xkAAAAASUVORK5CYII=';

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
    }

    private function admin(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    private function pending(string $action, ?string $subjectType = null, ?int $subjectId = null, array $payload = [], ?\DateTimeInterface $expiresAt = null): PendingAction
    {
        return PendingAction::create([
            'chat_id' => '7442442206',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload' => $payload,
            'status' => 'pending',
            'expires_at' => $expiresAt ?? now()->addHours(24),
        ]);
    }

    private function shipmentFor(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'user_id' => $owner->id,
            'status' => 'delivered',
            'sender_name' => 'Sender',
            'recipient_name' => 'Recipient',
        ], $overrides));
    }

    // ------------------------------------------------------------------
    // 1.7 — Approvals inbox
    // ------------------------------------------------------------------

    public function test_approvals_inbox_lists_and_filters_by_state(): void
    {
        $admin = $this->admin();
        $this->pending('claim_decide', Claim::class, 1, ['claim_id' => 1, 'decision' => 'approved', 'requested_by' => 'pending@example.com']);
        $this->pending('feature_toggle', Setting::class, null, ['key' => 'sms_enabled', 'value' => true, 'requested_by' => 'expired@example.com'], now()->subHour());
        $this->pending('hold_release', Shipment::class, 7, ['shipment_id' => 7, 'requested_by' => 'done@example.com'])->markExecuted('@ops');

        $this->actingAs($admin)->get(route('admin.approvals.index'))
            ->assertOk()
            ->assertSee('Approvals inbox')
            ->assertSee('pending@example.com')
            ->assertDontSee('expired@example.com')
            ->assertDontSee('done@example.com');

        $this->actingAs($admin)->get(route('admin.approvals.index', ['status' => 'expired']))
            ->assertOk()->assertSee('expired@example.com')->assertDontSee('pending@example.com');

        $this->actingAs($admin)->get(route('admin.approvals.index', ['status' => 'done']))
            ->assertOk()->assertSee('done@example.com')->assertDontSee('pending@example.com');

        $this->actingAs($admin)->get(route('admin.approvals.index', ['status' => 'all', 'action' => 'feature_toggle']))
            ->assertOk()->assertSee('expired@example.com')->assertDontSee('pending@example.com');
    }

    public function test_dashboard_shows_approvals_pending_kpi(): void
    {
        $this->pending('claim_decide', Claim::class, 1, ['claim_id' => 1, 'decision' => 'approved']);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Approvals pending')
            ->assertSee(route('admin.approvals.index'), false);
    }

    public function test_admin_can_approve_pending_action_once_through_the_shared_service(): void
    {
        $admin = $this->admin();
        $claim = Claim::create([
            'type' => 'damage',
            'subject' => 'Crushed box',
            'description' => 'Arrived damaged.',
            'status' => 'open',
        ]);
        $pending = $this->pending('claim_decide', Claim::class, $claim->id, [
            'claim_id' => $claim->id,
            'decision' => 'approved',
            'requested_by' => 'officer@example.com',
        ]);

        $this->actingAs($admin)->post(route('admin.approvals.approve', $pending))
            ->assertRedirect()
            ->assertSessionHas('success');

        $pending->refresh();
        $this->assertSame('done', $pending->status);
        $this->assertNotNull($pending->executed_at);
        $this->assertStringContainsString($admin->email, (string) $pending->executed_by);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'telegram_pending_executed']);

        // Replay is refused by the lock/status re-check; the claim is untouched.
        $this->actingAs($admin)->post(route('admin.approvals.approve', $pending))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('done', $pending->fresh()->status);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'telegram_pending_executed')->count());
    }

    public function test_admin_reject_records_reason_and_never_executes(): void
    {
        $admin = $this->admin();
        $claim = Claim::create([
            'type' => 'loss',
            'subject' => 'Lost parcel',
            'description' => 'Never arrived.',
            'status' => 'open',
        ]);
        $pending = $this->pending('claim_decide', Claim::class, $claim->id, [
            'claim_id' => $claim->id,
            'decision' => 'approved',
            'requested_by' => 'officer@example.com',
        ]);

        $this->actingAs($admin)->post(route('admin.approvals.reject', $pending), ['reason' => 'Duplicate of CL-9'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pending->refresh();
        $this->assertSame('rejected', $pending->status);
        $this->assertSame('Duplicate of CL-9', $pending->rejection_reason);
        $this->assertStringContainsString($admin->email, (string) $pending->rejected_by);
        $this->assertSame('open', $claim->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'telegram_pending_rejected']);
    }

    public function test_expired_action_cannot_be_approved_and_is_closed(): void
    {
        $admin = $this->admin();
        $claim = Claim::create([
            'type' => 'delay',
            'subject' => 'Late',
            'description' => 'Late.',
            'status' => 'open',
        ]);
        $pending = $this->pending('claim_decide', Claim::class, $claim->id, [
            'claim_id' => $claim->id,
            'decision' => 'approved',
        ], now()->subMinute());

        $this->actingAs($admin)->post(route('admin.approvals.approve', $pending))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertSame('open', $claim->fresh()->status);
    }

    public function test_non_admins_cannot_use_the_approvals_inbox(): void
    {
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);
        $customer = $this->customer();
        $pending = $this->pending('claim_decide', Claim::class, 1, ['claim_id' => 1, 'decision' => 'approved']);

        $this->actingAs($officer)->get(route('admin.approvals.index'))->assertForbidden();
        $this->actingAs($officer)->post(route('admin.approvals.approve', $pending))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.approvals.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.approvals.reject', $pending))->assertForbidden();
        $this->assertSame('pending', $pending->fresh()->status);
    }

    // ------------------------------------------------------------------
    // 2.3 — Proof-of-delivery downloads
    // ------------------------------------------------------------------

    private function podShipment(User $owner, array $overrides = []): Shipment
    {
        Storage::fake('local');
        Storage::disk('local')->put('pods/test/photo.png', base64_decode(self::PNG));
        Storage::disk('local')->put('pods/test/signature.png', base64_decode(self::PNG));

        return $this->shipmentFor($owner, array_merge([
            'pod_photo_path' => 'pods/test/photo.png',
            'pod_signature_path' => 'pods/test/signature.png',
            'pod_at' => now(),
        ], $overrides));
    }

    public function test_pod_photo_and_signature_are_served_to_the_owner(): void
    {
        $owner = $this->customer();
        $shipment = $this->podShipment($owner);

        $photo = $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'photo']));
        $photo->assertOk();
        $this->assertStringStartsWith('image/png', (string) $photo->headers->get('content-type'));
        $photo->assertHeader('x-content-type-options', 'nosniff');

        $sig = $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'signature']));
        $sig->assertOk();
        $this->assertStringStartsWith('image/png', (string) $sig->headers->get('content-type'));

        $download = $this->actingAs($owner)->get(route('user.shipments.pod', ['shipment' => $shipment, 'kind' => 'photo', 'download' => 1]));
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));
        $this->assertStringContainsString($shipment->tracking_number, (string) $download->headers->get('content-disposition'));
    }

    public function test_pod_is_forbidden_for_another_customer_and_unassigned_officer(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);
        $shipment = $this->podShipment($owner);

        $this->actingAs($other)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertForbidden();
        $this->actingAs($other)->get(route('user.shipments.pod', [$shipment, 'signature']))->assertForbidden();
        $this->actingAs($officer)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertForbidden();

        // Assigned officer and admins can view POD from the operations pages.
        $shipment->forceFill(['officer_id' => $officer->id])->save();
        $this->actingAs($officer)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertOk();
        $this->actingAs($this->admin())->get(route('user.shipments.pod', [$shipment, 'signature']))->assertOk();
    }

    public function test_pod_returns_404_when_no_proof_is_on_file(): void
    {
        Storage::fake('local');
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner, ['pod_photo_path' => null, 'pod_signature_path' => null]);

        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertNotFound();
        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'signature']))->assertNotFound();
    }

    public function test_shipment_page_shows_pod_thumbnails_and_delivery_change_actions(): void
    {
        $owner = $this->customer();
        $shipment = $this->podShipment($owner, ['status' => 'in_transit']);

        $this->actingAs($owner)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee(route('user.shipments.pod', [$shipment, 'photo']), false)
            ->assertSee(route('user.shipments.pod', [$shipment, 'signature']), false)
            ->assertSee('Request a delivery change')
            ->assertSee('Dispute this delivery')
            ->assertSee('#delivery-change', false);

        // The list view exposes a POD link/thumbnail for shipments with proof.
        $this->actingAs($owner)->get(route('user.shipments.index'))
            ->assertOk()
            ->assertSee('pod-link', false)
            ->assertSee(route('user.shipments.pod', [$shipment, 'photo']), false);
    }

    // ------------------------------------------------------------------
    // 1.2 — Customer 360
    // ------------------------------------------------------------------

    public function test_customer_360_renders_all_sections_and_actions(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer, ['status' => 'in_transit']);
        Claim::create([
            'user_id' => $customer->id,
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'delay',
            'subject' => 'Late delivery',
            'description' => 'Still waiting.',
            'status' => 'open',
        ]);
        SupportTicket::create([
            'user_id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'subject' => 'Where is my parcel?',
            'message' => 'Please help.',
            'status' => 'open',
        ]);
        PaymentCapture::create([
            'user_id' => $customer->id,
            'shipment_id' => $shipment->id,
            'amount' => '42.50',
            'currency' => 'USD',
            'brand' => 'Visa',
            'last4' => '4242',
            'status' => 'charged',
        ]);
        ShipmentTemplate::create([
            'user_id' => $customer->id,
            'name' => 'Weekly return',
            'payload' => ['sender_city' => 'Memphis', 'recipient_city' => 'Dallas'],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.show', $customer));
        $response->assertOk()
            ->assertSee('Customer 360')
            ->assertSee('Account &amp; profile', false)
            ->assertSee('Delivery preferences')
            ->assertSee('Incoming shipments')
            ->assertSee('Templates')
            ->assertSee('Claims &amp; tickets', false)
            ->assertSee('Payments')
            ->assertSee('Sign-in security')
            ->assertSee('Activity &amp; audit', false)
            // quick stats + section content
            ->assertSee('At a glance')
            ->assertSee('Weekly return')
            ->assertSee('Where is my parcel?')
            ->assertSee('Late delivery')
            ->assertSee('****4242')
            // preserved management actions
            ->assertSee(route('admin.users.toggle', $customer), false)
            ->assertSee(route('admin.users.reset-password', $customer), false)
            ->assertSee(route('admin.users.force-logout', $customer), false)
            ->assertSee(route('admin.users.controls.delivery', $customer), false)
            ->assertSee(route('admin.users.controls.staff', $customer), false)
            ->assertSee(route('admin.users.controls.security', $customer), false)
            ->assertSee(route('admin.users.destroy', $customer), false)
            ->assertSee('data-tabs', false);

        // Officers cannot open the admin customer page.
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);
        $this->actingAs($officer)->get(route('admin.users.show', $customer))->assertForbidden();
    }

    // ------------------------------------------------------------------
    // 2.1 — Notification centre matrix
    // ------------------------------------------------------------------

    public function test_notification_preferences_matrix_persists_per_event_channels(): void
    {
        $user = $this->customer();
        $user->forceFill(['notification_prefs' => ['telegram' => true]])->save();

        $this->actingAs($user)->post(route('portal.notifications.prefs'), [
            'prefs' => [
                'delivered_in_app' => '1',
                'delivered_sms' => '1',
                'status_change_in_app' => '1',
                'ticket_reply_email' => '1',
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $prefs = $user->fresh()->notificationPrefs();
        $this->assertTrue($prefs['delivered_in_app']);
        $this->assertFalse($prefs['delivered_email']);
        $this->assertTrue($prefs['delivered_sms']);
        $this->assertTrue($prefs['status_change_in_app']);
        $this->assertFalse($prefs['status_change_email']);
        $this->assertTrue($prefs['ticket_reply_email']);
        $this->assertFalse($prefs['ticket_reply_in_app']);
        // Master switches are derived from the matrix.
        $this->assertTrue($prefs['in_app']);
        $this->assertTrue($prefs['email']);
        $this->assertTrue($prefs['sms']);
        // Legacy row flags stay in sync; ops-only Telegram pref is never clobbered.
        $this->assertTrue($prefs['delivered']);
        $this->assertTrue($prefs['ticket_reply']);
        $this->assertTrue($prefs['telegram']);

        // Turning every SMS cell off turns the derived SMS master off as well.
        $this->actingAs($user)->post(route('portal.notifications.prefs'), [
            'prefs' => ['delivered_in_app' => '1'],
        ])->assertRedirect();
        $prefs = $user->fresh()->notificationPrefs();
        $this->assertFalse($prefs['sms']);
        $this->assertFalse($prefs['email']);
        $this->assertTrue($prefs['in_app']);
    }

    public function test_notifications_page_renders_matrix_without_telegram_toggle(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->get(route('portal.notifications.index'))
            ->assertOk()
            ->assertSee('Notification preferences')
            ->assertSee('What each category covers')
            ->assertSee('name="prefs[delivered_in_app]"', false)
            ->assertSee('name="prefs[delivered_email]"', false)
            ->assertSee('name="prefs[delivered_sms]"', false)
            ->assertSee('Quiet hint')
            ->assertDontSee('name="prefs[telegram]"', false);
    }

    public function test_notify_service_respects_the_per_event_channel_matrix(): void
    {
        $user = $this->customer();
        $notify = app(NotifyService::class);

        // Event on, in-app on, email/sms off → in-app note created.
        $user->forceFill(['notification_prefs' => [
            'in_app' => true, 'email' => false, 'sms' => false, 'telegram' => false,
            'delivered' => true, 'delivered_in_app' => true, 'delivered_email' => false, 'delivered_sms' => false,
        ]])->save();
        $note = $notify->push($user, 'delivered', 'Delivered', 'Your parcel arrived.', null, '123456789012');
        $this->assertNotNull($note);
        $this->assertDatabaseHas('notifications', ['user_id' => $user->id, 'type' => 'delivered']);

        // Same event, in-app cell off → no in-app note.
        $user->forceFill(['notification_prefs' => [
            'in_app' => true, 'email' => false, 'sms' => false, 'telegram' => false,
            'delivered' => true, 'delivered_in_app' => false, 'delivered_email' => false, 'delivered_sms' => false,
        ]])->save();
        $this->assertNull($notify->push($user, 'delivered', 'Delivered 2', 'Body', null, '123456789012'));

        // Legacy prefs without per-cell keys fall back to the old event flag.
        $user->forceFill(['notification_prefs' => [
            'in_app' => true, 'email' => false, 'sms' => false, 'telegram' => false, 'delivered' => false,
        ]])->save();
        $this->assertNull($notify->push($user, 'delivered', 'Delivered 3', 'Body', null, '123456789012'));

        // A different event's cell is unaffected.
        $user->forceFill(['notification_prefs' => [
            'in_app' => true, 'email' => false, 'sms' => false, 'telegram' => false,
            'status_change' => true, 'status_change_in_app' => true,
            'delivered_in_app' => false,
        ]])->save();
        $this->assertNotNull($notify->push($user, 'status_changed', 'In transit', 'Moved.', null, '123456789012'));
    }

    public function test_notifications_mark_all_read_still_works(): void
    {
        $user = $this->customer();
        \App\Models\UserNotification::create(['user_id' => $user->id, 'type' => 'delivered', 'title' => 'Hi']);
        $this->actingAs($user)->post(route('portal.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $user->notifications()->whereNull('read_at')->count());
    }
}

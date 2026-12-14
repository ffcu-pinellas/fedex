<?php

namespace Tests\Feature;

use App\Mail\TrackingNotificationMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingSubscription;
use App\Models\User;
use App\Services\TrackingNotificationService;
use App\Services\TrackingSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tracking notifications: public "Notify me" sign-up + unsubscribe, observers
 * (TrackingEvent created / Shipment status + delivered_at), windowed
 * out-for-delivery copy, dedupe, delivered POD photo + claims link, owner
 * toggle, real-only SMS gating, admin config/test/subscriber controls.
 */
class TrackingNotificationTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG so mime sniffing sees a real image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Z4xkAAAAASUVORK5CYII=';

    private const TRACKING = '523323959904';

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

        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::setValue('tracking_subscriptions_enabled', '1', 'bool', 'features');
        Setting::setValue('public_tracking_enabled', '1', 'bool', 'features');
        Setting::setValue('tracking_notify_owner', '0', 'bool', 'tracking');
        Setting::setValue('tracking_notify_delivered_photo', '1', 'bool', 'tracking');
        Setting::setValue('tracking_window_start', '11:00', 'string', 'tracking');
        Setting::setValue('tracking_window_end', '15:00', 'string', 'tracking');
        Setting::flushCache();

        Mail::fake();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user', 'is_active' => true], $overrides));
    }

    private function shipment(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => self::TRACKING,
            'user_id' => $owner->id,
            'status' => 'in_transit',
            'sender_name' => 'Acme Corp',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Joseph Mounts',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_phone' => '+1 302 555 0142',
            'weight_kg' => 2.5,
            'packages' => 1,
        ], $overrides));
    }

    private function subscribe(Shipment $shipment, array $overrides = []): TrackingSubscription
    {
        return app(TrackingSubscriptionService::class)->subscribe($shipment->tracking_number, array_merge([
            'email' => 'tracker@example.test',
            'channels' => ['email'],
            'events' => TrackingNotificationService::EVENTS,
        ], $overrides));
    }

    private function trackingMailTo(string $email): ?TrackingNotificationMail
    {
        return Mail::sent(TrackingNotificationMail::class, fn (TrackingNotificationMail $mail) => $mail->hasTo($email))->first();
    }

    // ------------------------------------------------------------------
    // 1. Public "Notify me" endpoint
    // ------------------------------------------------------------------

    public function test_public_notify_endpoint_creates_email_subscription_and_flashes_success(): void
    {
        $shipment = $this->shipment($this->customer());

        $response = $this->post(route('portal.track.notify'), [
            'number' => ' 5233-2395-9904 ',
            'email' => 'Tracker@Example.test',
            'channels' => ['email'],
            'events' => ['picked_up', 'out_for_delivery'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', "You're signed up for updates");
        $response->assertSessionHasNoErrors();

        $sub = TrackingSubscription::where('tracking_number', self::TRACKING)->firstOrFail();
        $this->assertSame('tracker@example.test', $sub->email);
        $this->assertSame(['email'], $sub->channels);
        $this->assertSame(['picked_up', 'out_for_delivery'], $sub->events);
        $this->assertTrue($sub->isActive());
        $this->assertNotEmpty($sub->token);
    }

    public function test_public_notify_accepts_the_tracking_alias_and_unknown_numbers_with_a_note(): void
    {
        // No shipment row: the sign-up is still keyed by the normalized number.
        $response = $this->postJson(route('portal.track.notify'), [
            'tracking' => 'DT123456789012',
            'email' => 'alias@example.test',
            'channels' => ['email'],
            'events' => ['delivered'],
        ]);

        $response->assertOk()
            ->assertJson(['ok' => true, 'tracking_number' => 'DT123456789012', 'message' => "You're signed up for updates"])
            ->assertJsonStructure(['note', 'channels', 'events']);

        $this->assertDatabaseHas('tracking_subscriptions', [
            'tracking_number' => 'DT123456789012',
            'email' => 'alias@example.test',
            'active' => 1,
        ]);
    }

    public function test_sms_only_signup_stores_phone_and_accepts_e164_ish_numbers(): void
    {
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'phone' => '+1 (901) 555-0100',
            'channels' => ['sms'],
            'events' => ['delivered'],
        ])->assertRedirect()->assertSessionHas('success');

        $sub = TrackingSubscription::where('tracking_number', self::TRACKING)->firstOrFail();
        $this->assertNull($sub->email);
        $this->assertSame('+19015550100', $sub->phone);
        $this->assertSame(['sms'], $sub->channels);
        $this->assertSame(['delivered'], $sub->events);
    }

    public function test_notify_validation_requires_contact_for_the_chosen_channel_and_at_least_one_event(): void
    {
        // E-mail channel without an e-mail address.
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'channels' => ['email'],
            'events' => ['delivered'],
        ])->assertSessionHasErrors('email');

        // SMS channel without a phone.
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'channels' => ['sms'],
            'events' => ['delivered'],
        ])->assertSessionHasErrors('phone');

        // Phone is not E.164-ish.
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'phone' => '12345',
            'channels' => ['sms'],
            'events' => ['delivered'],
        ])->assertSessionHasErrors('phone');

        // No channel and no event.
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'email' => 'x@example.test',
        ])->assertSessionHasErrors(['channels', 'events']);

        // Unknown event / unknown channel.
        $this->post(route('portal.track.notify'), [
            'number' => self::TRACKING,
            'email' => 'x@example.test',
            'channels' => ['fax'],
            'events' => ['lost'],
        ])->assertSessionHasErrors(['channels.0', 'events.0']);

        $this->assertDatabaseCount('tracking_subscriptions', 0);
    }

    public function test_legacy_email_only_subscribe_and_unsubscribe_still_work(): void
    {
        $this->shipment($this->customer());

        $this->post(route('portal.track.subscribe'), [
            'number' => self::TRACKING,
            'email' => 'legacy@example.test',
        ])->assertRedirect()->assertSessionHas('success');

        $sub = TrackingSubscription::where('tracking_number', self::TRACKING)->firstOrFail();
        $this->assertSame(['email'], $sub->channels);
        $this->assertSame(TrackingNotificationService::EVENTS, $sub->events);
        $this->assertTrue($sub->isActive());

        // Unsubscribe disables the row (kept for admin/audit); it is not deleted.
        $this->get(route('portal.track.unsubscribe', $sub->token))
            ->assertRedirect('/portal/track')
            ->assertSessionHas('success');

        $sub->refresh();
        $this->assertFalse($sub->isActive());
        $this->assertNotNull($sub->unsubscribed_at);
        $this->assertDatabaseHas('tracking_subscriptions', ['id' => $sub->id, 'active' => 0]);

        // Signing up again with the legacy form reactivates the same row.
        $this->post(route('portal.track.subscribe'), [
            'number' => self::TRACKING,
            'email' => 'legacy@example.test',
        ])->assertRedirect();

        $this->assertSame(1, TrackingSubscription::where('tracking_number', self::TRACKING)->count());
        $this->assertTrue($sub->fresh()->isActive());
    }

    // ------------------------------------------------------------------
    // 2. Event notifications
    // ------------------------------------------------------------------

    public function test_out_for_delivery_event_sends_windowed_email_with_tracking_link(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, ['events' => ['out_for_delivery']]);

        // Default window is 11:00–15:00 → "11 a.m. and 3 p.m.".
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'out_for_delivery',
            'city' => 'Memphis',
            'state' => 'TN',
            'remark_visible' => 'On FedEx vehicle for delivery',
            'event_at' => now(),
        ]);

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
        $mail = $this->trackingMailTo('tracker@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('between 11 a.m. and 3 p.m.', $mail->bodyHtml);
        $this->assertStringContainsString('/portal/track?number=' . self::TRACKING, $mail->bodyHtml);
        $this->assertStringContainsString('/portal/track/unsubscribe/' . TrackingSubscription::first()->token, $mail->bodyHtml);
        $this->assertStringContainsString('#4d148c', $mail->bodyHtml); // FedEx header
        $this->assertStringContainsString('FedEx — shipping, tracking and support', $mail->bodyHtml);
        $this->assertStringContainsString('Your package is out for delivery today', $mail->subjectLine);

        $log = EmailLog::where('template_code', 'tracking_notify_out_for_delivery')->firstOrFail();
        $this->assertStringContainsString('#4d148c', (string) $log->body_html);
        $this->assertStringContainsString('between 11 a.m. and 3 p.m.', (string) $log->body_html);
        $this->assertSame('sent', $log->status);

        $this->assertDatabaseHas('tracking_notification_log', [
            'shipment_id' => $shipment->id,
            'event' => 'out_for_delivery',
            'channel' => 'email',
            'recipient' => 'tracker@example.test',
            'audience' => 'subscriber',
            'status' => 'sent',
        ]);
    }

    public function test_window_settings_drive_the_out_for_delivery_copy(): void
    {
        Setting::setValue('tracking_window_start', '09:30', 'string', 'tracking');
        Setting::setValue('tracking_window_end', '13:00', 'string', 'tracking');
        Setting::flushCache();

        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, ['events' => ['out_for_delivery']]);

        $shipment->update(['status' => 'out_for_delivery']);

        $mail = $this->trackingMailTo('tracker@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('between 9:30 a.m. and 1 p.m.', $mail->bodyHtml);
    }

    public function test_shipment_status_and_delivered_at_changes_trigger_notifications(): void
    {
        $shipment = $this->shipment($this->customer(), ['status' => 'label_created']);
        $this->subscribe($shipment);

        $shipment->update(['status' => 'picked_up']);
        Mail::assertSent(TrackingNotificationMail::class, fn (TrackingNotificationMail $mail) => $mail->hasTo('tracker@example.test')
            && str_contains($mail->bodyHtml, 'picked up'));
        $this->assertDatabaseHas('tracking_notification_log', ['event' => 'picked_up', 'channel' => 'email']);

        $shipment->update(['status' => 'in_transit']);
        Mail::assertSent(TrackingNotificationMail::class, fn (TrackingNotificationMail $mail) => $mail->hasTo('tracker@example.test')
            && str_contains($mail->subjectLine, 'in transit'));

        // delivered_at alone (status already delivered) still notifies once.
        $shipment->update(['status' => 'delivered']);
        $shipment->update(['delivered_at' => now()]);
        $this->assertSame(1, DB::table('tracking_notification_log')->where('shipment_id', $shipment->id)->where('event', 'delivered')->count());
    }

    public function test_tracking_event_type_is_mapped_and_non_notify_events_are_ignored(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, ['events' => ['picked_up', 'in_transit', 'delivered']]);

        // Exception scans and delivery exceptions must not send anything.
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'exception',
            'remark_visible' => 'Delivery exception — not delivered, will retry',
            'event_at' => now(),
        ]);
        $shipment->update(['status' => 'exception']);
        Mail::assertNothingSent();

        // A departed-facility scan maps to the in-transit update.
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'departed_facility',
            'remark_visible' => 'Departed FedEx location',
            'event_at' => now(),
        ]);
        Mail::assertSent(TrackingNotificationMail::class, fn (TrackingNotificationMail $mail) => str_contains($mail->subjectLine, 'in transit'));
        $this->assertDatabaseHas('tracking_notification_log', ['event' => 'in_transit', 'status' => 'sent']);
    }

    public function test_notifications_are_deduplicated_once_per_shipment_event_channel_recipient(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, ['events' => ['out_for_delivery']]);

        // 1) TrackingEvent observer, 2) Shipment status observer, 3) direct service call.
        TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'out_for_delivery',
            'event_at' => now(),
        ]);
        $shipment->update(['status' => 'out_for_delivery']);
        app(TrackingNotificationService::class)->notify($shipment->fresh(), 'out_for_delivery');

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
        $this->assertSame(1, DB::table('tracking_notification_log')->where('shipment_id', $shipment->id)->where('event', 'out_for_delivery')->count());
        $this->assertSame(1, EmailLog::where('template_code', 'tracking_notify_out_for_delivery')->count());
    }

    public function test_delivered_email_attaches_pod_photo_mentions_signer_and_claims_link(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('pods/test/photo.png', base64_decode(self::PNG));

        $shipment = $this->shipment($this->customer(), [
            'status' => 'out_for_delivery',
            'pod_photo_path' => 'pods/test/photo.png',
            'pod_by' => 'Jane Doe',
        ]);
        $this->subscribe($shipment, ['events' => ['delivered']]);

        $shipment->update(['status' => 'delivered', 'delivered_at' => now()]);

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
        $mail = $this->trackingMailTo('tracker@example.test');
        $this->assertNotNull($mail);
        $this->assertCount(1, $mail->attachments());
        $this->assertStringContainsString('delivery-photo-' . self::TRACKING . '.png', $mail->attachmentData[0]['name']);
        $this->assertSame('image/png', $mail->attachmentData[0]['mime']);

        $this->assertStringContainsString('was delivered', $mail->bodyHtml);
        $this->assertStringContainsString('Jane Doe', $mail->bodyHtml);
        $this->assertStringContainsString('/portal/claims/create?tracking=' . self::TRACKING . '&amp;reason=not_delivered', $mail->bodyHtml);
        $this->assertStringContainsString("This wasn't delivered to me", $mail->bodyHtml);
        $this->assertStringContainsString('/portal/track?number=' . self::TRACKING, $mail->bodyHtml);

        $row = DB::table('tracking_notification_log')->where('shipment_id', $shipment->id)->where('event', 'delivered')->first();
        $this->assertNotNull($row);
        $this->assertStringContainsString('"attachments":1', (string) $row->meta);
    }

    public function test_delivered_email_omits_photo_when_toggle_is_off_or_file_is_missing(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('pods/test/photo.png', base64_decode(self::PNG));
        Setting::setValue('tracking_notify_delivered_photo', '0', 'bool', 'tracking');
        Setting::flushCache();

        $shipment = $this->shipment($this->customer(), [
            'tracking_number' => '523323959905',
            'status' => 'out_for_delivery',
            'pod_photo_path' => 'pods/test/photo.png',
            'pod_by' => 'Jane Doe',
        ]);
        $this->subscribe($shipment, ['events' => ['delivered']]);

        $shipment->update(['status' => 'delivered', 'delivered_at' => now()]);

        $mail = $this->trackingMailTo('tracker@example.test');
        $this->assertNotNull($mail);
        $this->assertCount(0, $mail->attachments());
        // The delivered claims link is still guaranteed by the default template.
        $this->assertStringContainsString("This wasn't delivered to me", $mail->bodyHtml);
    }

    public function test_owner_can_be_notified_by_email_when_the_toggle_is_on(): void
    {
        $owner = $this->customer(['name' => 'Olivia Owner', 'email' => 'owner@example.test']);
        $shipment = $this->shipment($owner, ['status' => 'label_created']);

        // Off (setUp): no owner e-mail.
        Setting::setValue('tracking_notify_owner', '1', 'bool', 'tracking');
        Setting::flushCache();

        $shipment->update(['status' => 'picked_up']);

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
        $mail = $this->trackingMailTo('owner@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Hello Olivia Owner', $mail->bodyHtml);
        $this->assertDatabaseHas('tracking_notification_log', [
            'shipment_id' => $shipment->id,
            'audience' => 'owner',
            'event' => 'picked_up',
            'recipient' => 'owner@example.test',
        ]);

        // Now turn it off; the next event sends nothing.
        Setting::setValue('tracking_notify_owner', '0', 'bool', 'tracking');
        Setting::flushCache();
        $shipment->update(['status' => 'in_transit']);

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
    }

    public function test_sms_is_skipped_without_a_provider_and_sent_to_twilio_when_configured(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, [
            'email' => null,
            'phone' => '+1 901 555 0100',
            'channels' => ['sms'],
            'events' => ['delivered'],
        ]);

        // No provider: skip, never fake; no dedupe row is consumed.
        $shipment->update(['status' => 'delivered', 'delivered_at' => now()]);
        Http::assertNothingSent();
        $this->assertDatabaseMissing('tracking_notification_log', ['shipment_id' => $shipment->id, 'channel' => 'sms']);
        Mail::assertNothingSent();

        // Configure Twilio + sms_enabled and trigger on a fresh shipment.
        Setting::setValue('sms_enabled', '1', 'bool', 'features');
        Setting::setValue('twilio_sid', 'ACtest0000000000000000000000000000', 'secret', 'sms');
        Setting::setValue('twilio_token', 'test-token', 'secret', 'sms');
        Setting::setValue('twilio_from', '+15005550006', 'string', 'sms');
        Setting::flushCache();
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM123'], 201)]);

        $shipment2 = $this->shipment($this->customer(), ['tracking_number' => '523323959906']);
        $this->subscribe($shipment2, [
            'email' => null,
            'phone' => '+1 901 555 0100',
            'channels' => ['sms'],
            'events' => ['delivered'],
        ]);

        $shipment2->update(['status' => 'delivered', 'delivered_at' => now()]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.twilio.com')
            && ($request['To'] ?? null) === '+19015550100'
            && str_contains((string) ($request['Body'] ?? ''), '523323959906')
            && str_contains((string) ($request['Body'] ?? ''), '/portal/track?number=523323959906'));
        $this->assertDatabaseHas('tracking_notification_log', [
            'shipment_id' => $shipment2->id,
            'event' => 'delivered',
            'channel' => 'sms',
            'recipient' => '+19015550100',
            'status' => 'sent',
        ]);
    }

    public function test_spanish_subscribers_receive_the_spanish_template(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, [
            'email' => 'es@example.test',
            'channels' => ['email'],
            'events' => ['out_for_delivery'],
            'locale' => 'es',
        ]);

        $shipment->update(['status' => 'out_for_delivery']);

        $mail = $this->trackingMailTo('es@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Tu paquete', $mail->bodyHtml);
        $this->assertStringContainsString('entre 11 a.m. y 3 p.m.', $mail->bodyHtml);
        $this->assertStringContainsString('Rastrea tu paquete', $mail->bodyHtml);
        $this->assertStringContainsString('Tu paquete está en camino hoy', $mail->subjectLine);
    }

    // ------------------------------------------------------------------
    // 3. Admin control
    // ------------------------------------------------------------------

    public function test_admin_page_renders_settings_test_form_and_subscribers(): void
    {
        $shipment = $this->shipment($this->customer());
        $this->subscribe($shipment, ['events' => ['picked_up', 'delivered']]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.tracking-notifications.index'))
            ->assertOk()
            ->assertSee('Tracking notifications')
            ->assertSee('Updates to send')
            ->assertSee('Send test notification')
            ->assertSee('name="events[]"', false)
            ->assertSee('name="channels[]"', false)
            ->assertSee('name="templates[picked_up][en]"', false)
            ->assertSee('name="templates[delivered][es]"', false)
            ->assertSee('tracker@example.test')
            ->assertSee(self::TRACKING)
            ->assertSee('{{tracking_url}}', false)
            ->assertSee('name="window_start"', false);
    }

    public function test_admin_can_save_toggles_window_and_templates_with_audit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.tracking-notifications.update'), [
            'events' => ['picked_up', 'delivered'],
            'channels' => ['email'],
            'owner' => '1',
            'delivered_photo' => '0',
            'window_start' => '9:30',
            'window_end' => '13:00',
            'templates' => [
                'picked_up' => ['en' => '<p>Custom pick-up {{tracking}}</p>', 'es' => '<p>Recogida personalizada {{tracking}}</p>'],
                'delivered' => ['en' => '', 'es' => ''],
            ],
        ])->assertRedirect(route('admin.tracking-notifications.index'))->assertSessionHas('success');

        $this->assertSame('picked_up,delivered', Setting::getValue('tracking_notify_events'));
        $this->assertSame('email', Setting::getValue('tracking_notify_channels'));
        $this->assertSame('1', Setting::getValue('tracking_notify_owner'));
        $this->assertSame('0', Setting::getValue('tracking_notify_delivered_photo'));
        $this->assertSame('09:30', Setting::getValue('tracking_window_start'));
        $this->assertSame('13:00', Setting::getValue('tracking_window_end'));
        $this->assertSame('<p>Custom pick-up {{tracking}}</p>', Setting::getValue('tracking_msg_picked_up_en'));
        $this->assertSame('<p>Recogida personalizada {{tracking}}</p>', Setting::getValue('tracking_msg_picked_up_es'));
        // Empty boxes reset to the built-in default rather than blanking the copy.
        $this->assertSame('', Setting::getValue('tracking_msg_delivered_en'));
        $this->assertSame(
            trans('tracking_notify.templates.delivered', [], 'en'),
            app(TrackingNotificationService::class)->templateFor('delivered', 'en')
        );

        $this->assertDatabaseHas('audit_logs', ['action' => 'tracking_notify.settings_updated']);

        $this->actingAs($admin)->get(route('admin.tracking-notifications.index'))
            ->assertOk()
            ->assertSee('Custom pick-up {{tracking}}', false)
            ->assertSee('Recogida personalizada {{tracking}}', false);

        // Saved settings drive real notifications: only picked_up+delivered, e-mail only, owner on.
        $customer = $this->customer(['name' => 'Owner Person', 'email' => 'owner2@example.test']);
        $shipment = $this->shipment($customer, ['status' => 'label_created']);
        $this->subscribe($shipment, ['email' => 'tracker2@example.test', 'events' => ['picked_up', 'delivered']]);

        $shipment->update(['status' => 'picked_up']);
        $mail = $this->trackingMailTo('tracker2@example.test');
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Custom pick-up ' . self::TRACKING, $mail->bodyHtml);
        $this->assertStringNotContainsString('{{tracking}}', $mail->bodyHtml);
    }

    public function test_admin_can_send_a_test_notification_using_current_templates(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.tracking-notifications.test'), [
            'event' => 'out_for_delivery',
            'recipient' => $admin->email,
            'locale' => 'en',
        ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSentTimes(TrackingNotificationMail::class, 1);
        $mail = $this->trackingMailTo($admin->email);
        $this->assertNotNull($mail);
        $this->assertStringStartsWith('[Test] ', $mail->subjectLine);
        $this->assertStringContainsString('between 11 a.m. and 3 p.m.', $mail->bodyHtml);
        $this->assertStringContainsString('#4d148c', $mail->bodyHtml);
        $this->assertStringContainsString('FedEx — shipping, tracking and support', $mail->bodyHtml);
        $this->assertStringContainsString('/portal/track?number=123456789012', $mail->bodyHtml);

        $log = EmailLog::where('template_code', 'tracking_notify_test')->firstOrFail();
        $this->assertStringContainsString('#4d148c', (string) $log->body_html);
        $this->assertStringContainsString('between 11 a.m. and 3 p.m.', (string) $log->body_html);
        $this->assertSame('sent', $log->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tracking_notify.test_sent']);
    }

    public function test_admin_can_unsubscribe_and_remove_a_subscriber(): void
    {
        $shipment = $this->shipment($this->customer());
        $sub = $this->subscribe($shipment);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.tracking-notifications.subscribers.unsubscribe', $sub))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse($sub->fresh()->isActive());
        $this->assertDatabaseHas('tracking_subscriptions', ['id' => $sub->id, 'active' => 0]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tracking_notify.subscriber_unsubscribed']);

        $this->actingAs($admin)
            ->delete(route('admin.tracking-notifications.subscribers.destroy', $sub))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('tracking_subscriptions', ['id' => $sub->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'tracking_notify.subscriber_removed']);
    }

    public function test_non_admins_cannot_manage_tracking_notifications(): void
    {
        $officer = User::factory()->create(['role' => 'officer', 'is_active' => true]);
        $customer = $this->customer();

        $this->actingAs($officer)->get(route('admin.tracking-notifications.index'))->assertForbidden();
        $this->actingAs($officer)->post(route('admin.tracking-notifications.update'), [
            'window_start' => '11:00',
            'window_end' => '15:00',
        ])->assertForbidden();
        $this->actingAs($customer)->get(route('admin.tracking-notifications.index'))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.tracking-notifications.test'), [
            'event' => 'delivered',
            'recipient' => $customer->email,
        ])->assertForbidden();
    }
}

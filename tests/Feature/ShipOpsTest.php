<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\PublicController;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\TrackingNumber;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\ShipmentInvalidationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ship-ops: POD upload / per-file remove / remove-all for any shipment, and
 * tracking-number / shipment invalidation + restore (service, HTTP, audit,
 * tracking list override, public tracking/POD hiding).
 */
class ShipOpsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake('local');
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

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function admin(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    private function nextTrackingNumber(): string
    {
        do {
            $number = (string) random_int(100000000000, 999999999999);
        } while (
            Shipment::withTrashed()->where('tracking_number', $number)->exists()
            || TrackingNumber::where('number', $number)->exists()
        );

        return $number;
    }

    private function shipmentFor(?User $owner, array $overrides = [], bool $withTrackingRow = true): Shipment
    {
        $number = $overrides['tracking_number'] ?? $this->nextTrackingNumber();
        unset($overrides['tracking_number']);

        $shipment = Shipment::create(array_merge([
            'tracking_number' => $number,
            'user_id' => $owner?->id,
            'status' => 'in_transit',
            'sender_name' => 'Sender',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Recipient',
            'recipient_city' => 'Dallas',
            'recipient_state' => 'TX',
        ], $overrides));

        if ($withTrackingRow) {
            $row = TrackingNumber::create([
                'number' => $number,
                'format' => '12',
                'status' => 'assigned',
                'shipment_id' => $shipment->id,
            ]);
            $shipment->forceFill(['tracking_number_id' => $row->id])->save();
        }

        return $shipment->fresh();
    }

    private function podUpdate(Shipment $shipment, array $fields, ?User $actor = null)
    {
        return $this->actingAs($actor ?: $this->admin())
            ->post(route('admin.shipments.pod.update', $shipment), $fields);
    }

    // ------------------------------------------------------------------
    // POD: admin UI + uploads / independent removals / remove-all
    // ------------------------------------------------------------------

    public function test_admin_shipment_page_shows_pod_editor_and_tracking_control_for_a_user_owned_shipment(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner);

        $response = $this->actingAs($admin)->get(route('admin.shipments.show', $shipment));

        $response->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee('No proof yet')
            ->assertSee('Save proof of delivery')
            ->assertSee(route('admin.shipments.pod.update', $shipment), false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="photo"', false)
            ->assertSee('name="signature"', false)
            // The page renders the tracking control even before any proof exists.
            ->assertSee('Tracking control')
            ->assertSee('Active')
            ->assertSee('Invalidate tracking & shipment')
            ->assertSee(route('admin.shipments.invalidate', $shipment), false)
            ->assertSee('name="reason"', false)
            // No proof on file yet: no remove controls or public previews.
            ->assertDontSee('Remove photo')
            ->assertDontSee('Remove signature')
            ->assertDontSee('Remove all proof')
            ->assertDontSee('Preview public POD photo');

        $this->assertStringContainsString($owner->name, $response->getContent());
    }

    public function test_admin_uploads_proof_for_non_delivered_user_owned_shipment_and_removes_files_independently(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner, ['status' => 'in_transit']);
        $tracking = $shipment->tracking_number;

        $photo = UploadedFile::fake()->image('doorstep.jpg', 160, 120);
        $signature = UploadedFile::fake()->image('signature.png', 120, 60);

        $this->podUpdate($shipment, [
            'photo' => $photo,
            'signature' => $signature,
            'pod_location' => 'Front desk, lobby',
            'pod_by' => 'Jane Receiver',
            'delivered_at' => '2026-12-14T14:30',
            'pod_at' => '2026-12-14T14:31',
        ], $admin)->assertRedirect()->assertSessionHas('success');

        $shipment->refresh();
        $photoPath = $shipment->pod_photo_path;
        $sigPath = $shipment->pod_signature_path;
        $this->assertStringStartsWith("pods/{$shipment->id}/", $photoPath);
        $this->assertStringStartsWith("pods/{$shipment->id}/", $sigPath);
        Storage::disk('local')->assertExists($photoPath);
        Storage::disk('local')->assertExists($sigPath);
        // Uploading proof never changes the shipment status.
        $this->assertSame('in_transit', $shipment->status);
        $this->assertSame('Front desk, lobby', $shipment->pod_location);
        $this->assertSame('Jane Receiver', $shipment->pod_by);
        $this->assertSame('2026-12-14 14:30', $shipment->delivered_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-14 14:31', $shipment->pod_at->format('Y-m-d H:i'));
        $audit = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['pod_photo_path', 'pod_signature_path', 'pod_location', 'pod_by', 'delivered_at', 'pod_at'],
            $audit->detailsArray()['changed']
        );

        // Admin page: previews + public POD preview link + explicit per-file remove + remove-all.
        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Remove photo')
            ->assertSee('Remove signature')
            ->assertSee('Remove all proof')
            ->assertSee('name="remove_photo"', false)
            ->assertSee('name="remove_signature"', false)
            ->assertSee('name="remove_all"', false)
            ->assertSee('Preview public POD photo')
            ->assertSee('Preview public POD signature')
            ->assertSee(route('portal.track.pod', ['tracking' => $tracking, 'kind' => 'photo']), false)
            ->assertSee(route('portal.track.pod', ['tracking' => $tracking, 'kind' => 'signature']), false)
            ->assertSee('Public proof links work only once the shipment status is Delivered');

        // Public POD preview 404s until the shipment is Delivered.
        $this->get(route('portal.track.pod', ['tracking' => $tracking, 'kind' => 'photo']))->assertNotFound();

        // Remove photo ONLY: stored photo file deleted, signature + metadata intact.
        $this->podUpdate($shipment, ['remove_photo' => '1'], $admin)
            ->assertRedirect()->assertSessionHas('success');
        $shipment->refresh();
        $this->assertNull($shipment->pod_photo_path);
        $this->assertSame($sigPath, $shipment->pod_signature_path);
        Storage::disk('local')->assertMissing($photoPath);
        Storage::disk('local')->assertExists($sigPath);
        $this->assertSame('Front desk, lobby', $shipment->pod_location);
        $this->assertSame('Jane Receiver', $shipment->pod_by);
        $this->assertSame('2026-12-14 14:30', $shipment->delivered_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-14 14:31', $shipment->pod_at->format('Y-m-d H:i'));
        $this->assertSame('in_transit', $shipment->status);
        $audit = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->latest('id')->firstOrFail();
        $this->assertSame(['pod_photo_path'], $audit->detailsArray()['changed']);

        // Remove signature ONLY: stored signature file deleted, metadata intact.
        $this->podUpdate($shipment, ['remove_signature' => '1'], $admin)
            ->assertRedirect()->assertSessionHas('success');
        $shipment->refresh();
        $this->assertNull($shipment->pod_signature_path);
        $this->assertNull($shipment->pod_photo_path);
        Storage::disk('local')->assertMissing($sigPath);
        $this->assertSame('Front desk, lobby', $shipment->pod_location);
        $this->assertSame('Jane Receiver', $shipment->pod_by);
        $this->assertSame('2026-12-14 14:30', $shipment->delivered_at->format('Y-m-d H:i'));
        $audit = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->latest('id')->firstOrFail();
        $this->assertSame(['pod_signature_path'], $audit->detailsArray()['changed']);

        // No files left: previews/remove buttons gone, metadata + remove-all remain.
        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Front desk, lobby')
            ->assertSee('Jane Receiver')
            ->assertDontSee('Remove photo')
            ->assertDontSee('Remove signature')
            ->assertSee('Remove all proof');
    }

    public function test_pod_upload_and_public_preview_work_for_a_guest_shipment(): void
    {
        $admin = $this->admin();
        $shipment = $this->shipmentFor(null, [
            'status' => 'delivered',
            'delivered_at' => '2026-12-13 10:00:00',
            'guest_name' => 'Guest Sender',
            'guest_email' => 'guest@example.com',
        ]);
        $tracking = $shipment->tracking_number;

        $this->podUpdate($shipment, [
            'photo' => UploadedFile::fake()->image('guest-proof.jpg', 120, 90),
            'pod_by' => 'Guest Receiver',
            'pod_location' => 'Porch',
        ], $admin)->assertRedirect()->assertSessionHas('success');

        $shipment->refresh();
        $this->assertNull($shipment->user_id);
        $this->assertStringStartsWith("pods/{$shipment->id}/", $shipment->pod_photo_path);
        Storage::disk('local')->assertExists($shipment->pod_photo_path);

        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Preview public POD photo')
            ->assertSee(route('portal.track.pod', ['tracking' => $tracking, 'kind' => 'photo']), false);

        // Public POD preview route serves the uploaded file once Delivered.
        $this->get(route('portal.track.pod', ['tracking' => $tracking, 'kind' => 'photo']))->assertOk();
        $this->assertNotNull(PublicController::lookup($tracking));
    }

    public function test_remove_all_proof_clears_files_metadata_and_dates_but_keeps_status_and_history(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner, ['status' => 'delivered']);
        $event = TrackingEvent::create([
            'shipment_id' => $shipment->id,
            'tracking_number' => $shipment->tracking_number,
            'type' => 'delivered',
            'event_at' => now(),
        ]);

        $this->podUpdate($shipment, [
            'photo' => UploadedFile::fake()->image('photo.jpg', 100, 80),
            'signature' => UploadedFile::fake()->image('signature.png', 100, 50),
            'pod_location' => 'Reception',
            'pod_by' => 'Signer',
            'delivered_at' => '2026-12-14T14:30',
            'pod_at' => '2026-12-14T14:31',
        ], $admin)->assertSessionHas('success');
        $shipment->refresh();
        $photoPath = $shipment->pod_photo_path;
        $sigPath = $shipment->pod_signature_path;
        $this->assertNotNull($photoPath);
        $this->assertNotNull($sigPath);

        $this->podUpdate($shipment, ['remove_all' => '1'], $admin)
            ->assertRedirect()->assertSessionHas('success');

        $shipment->refresh();
        $this->assertNull($shipment->pod_photo_path);
        $this->assertNull($shipment->pod_signature_path);
        $this->assertNull($shipment->pod_location);
        $this->assertNull($shipment->pod_by);
        $this->assertNull($shipment->pod_at);
        $this->assertNull($shipment->delivered_at);
        Storage::disk('local')->assertMissing($photoPath);
        Storage::disk('local')->assertMissing($sigPath);
        // Status and tracking history are deliberately untouched.
        $this->assertSame('delivered', $shipment->status);
        $this->assertDatabaseHas('tracking_events', ['id' => $event->id]);
        $this->assertSame(1, TrackingEvent::where('shipment_id', $shipment->id)->count());

        $audit = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->latest('id')->firstOrFail();
        $details = $audit->detailsArray();
        $this->assertTrue($details['remove_all']);
        $this->assertEqualsCanonicalizing(
            ['pod_photo_path', 'pod_signature_path', 'pod_location', 'pod_by', 'delivered_at', 'pod_at'],
            $details['changed']
        );

        // Repeating remove-all is a harmless no-op (no extra audit row).
        $auditCount = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->count();
        $this->podUpdate($shipment, ['remove_all' => '1'], $admin)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame($auditCount, AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->count());

        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('No proof yet')
            ->assertDontSee('Remove all proof')
            ->assertDontSee('Remove photo');
    }

    // ------------------------------------------------------------------
    // ShipmentInvalidationService
    // ------------------------------------------------------------------

    public function test_service_invalidates_by_shipment_and_keeps_delivery_proof(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner, [
            'status' => 'delivered',
            'delivered_at' => '2026-12-13 10:00:00',
            'pod_photo_path' => 'pods/x/photo.jpg',
            'pod_location' => 'Reception',
        ]);
        $number = $shipment->tracking_number;
        $row = TrackingNumber::where('number', $number)->firstOrFail();

        $result = app(ShipmentInvalidationService::class)->invalidate($shipment, 'Duplicate booking', 'admin');

        $this->assertInstanceOf(Shipment::class, $result);
        $this->assertSame($shipment->id, $result->id);

        $shipment->refresh();
        $this->assertSame('cancelled', $shipment->status);
        $this->assertTrue($shipment->isInvalidated());
        $this->assertNotNull($shipment->invalidated_at);
        $this->assertSame('Duplicate booking', $shipment->invalidated_reason);
        // Proof and delivered date are kept.
        $this->assertSame('2026-12-13 10:00', $shipment->delivered_at->format('Y-m-d H:i'));
        $this->assertSame('pods/x/photo.jpg', $shipment->pod_photo_path);
        $this->assertSame('Reception', $shipment->pod_location);

        $row->refresh();
        $this->assertSame('invalid', $row->status);
        $this->assertSame('Duplicate booking', $row->invalid_reason);
        $this->assertNotNull($row->invalidated_at);

        $audit = AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->firstOrFail();
        $details = $audit->detailsArray();
        $this->assertSame('Duplicate booking', $details['reason']);
        $this->assertSame('admin', $details['by']);
        $this->assertSame($number, $details['tracking_number']);
    }

    public function test_service_invalidates_by_tracking_string_and_repeat_calls_are_idempotent(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner, ['status' => 'in_transit']);
        $number = $shipment->tracking_number;
        $spaced = substr($number, 0, 4) . ' ' . substr($number, 4, 4) . ' ' . substr($number, 8);
        $svc = app(ShipmentInvalidationService::class);

        $first = $svc->invalidate($spaced, 'Fraud check', 'telegram');
        $this->assertNotNull($first);
        $this->assertSame($shipment->id, $first->id);
        $shipment->refresh();
        $this->assertSame('cancelled', $shipment->status);
        $this->assertSame('Fraud check', $shipment->invalidated_reason);
        $this->assertTrue($shipment->isInvalidated());
        $invalidatedAt = $shipment->invalidated_at->toDateTimeString();
        $this->assertSame('invalid', TrackingNumber::where('number', $number)->value('status'));

        // Repeat with a different reason: no rewrite, no duplicate audit.
        $second = $svc->invalidate($number, 'Second reason', 'admin');
        $this->assertNotNull($second);
        $this->assertSame($shipment->id, $second->id);
        $shipment->refresh();
        $this->assertSame($invalidatedAt, $shipment->invalidated_at->toDateTimeString());
        $this->assertSame('Fraud check', $shipment->invalidated_reason);
        $this->assertSame(1, AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->count());
        $this->assertSame('invalid', TrackingNumber::where('number', $number)->value('status'));
    }

    public function test_service_invalidates_and_restores_a_pool_only_tracking_number(): void
    {
        $number = $this->nextTrackingNumber();
        $row = TrackingNumber::create(['number' => $number, 'format' => '12', 'status' => 'available']);
        $svc = app(ShipmentInvalidationService::class);

        $this->assertNull($svc->invalidate($number, 'Stolen label', 'telegram'));
        $row->refresh();
        $this->assertSame('invalid', $row->status);
        $this->assertSame('Stolen label', $row->invalid_reason);
        $this->assertNotNull($row->invalidated_at);
        $audit = AuditLog::where('action', 'tracking.invalidated')->where('subject_id', $row->id)->firstOrFail();
        $this->assertSame('telegram', $audit->detailsArray()['by']);
        $this->assertSame('Stolen label', $audit->detailsArray()['reason']);

        // Idempotent repeat -> no second audit.
        $this->assertNull($svc->invalidate($number, 'Again', 'telegram'));
        $this->assertSame(1, AuditLog::where('action', 'tracking.invalidated')->where('subject_id', $row->id)->count());

        $this->assertNull($svc->restore($number, 'telegram'));
        $row->refresh();
        $this->assertSame('available', $row->status);
        $this->assertNull($row->invalid_reason);
        $this->assertNull($row->invalidated_at);
        $this->assertSame(1, AuditLog::where('action', 'tracking.reactivated')->where('subject_id', $row->id)->count());

        // Restoring again is a no-op.
        $this->assertNull($svc->restore($number, 'telegram'));
        $this->assertSame(1, AuditLog::where('action', 'tracking.reactivated')->where('subject_id', $row->id)->count());
    }

    public function test_service_creates_a_tracking_row_for_a_shipment_without_one_and_public_tracking_hides_it(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner, ['status' => 'in_transit'], withTrackingRow: false);
        $number = $shipment->tracking_number;

        $this->assertSame(0, TrackingNumber::where('number', $number)->count());
        $this->assertNotNull(PublicController::lookup($number));

        $svc = app(ShipmentInvalidationService::class);
        $svc->invalidate($shipment, 'Duplicate', 'admin');

        $row = TrackingNumber::where('number', $number)->firstOrFail();
        $this->assertSame('invalid', $row->status);
        $this->assertSame($shipment->id, $row->shipment_id);
        $this->assertSame($row->id, $shipment->fresh()->tracking_number_id);
        $this->assertNull(PublicController::lookup($number));

        $svc->restore($shipment, 'admin');
        $row->refresh();
        $this->assertSame('assigned', $row->status);
        $this->assertSame('label_created', $shipment->fresh()->status);
        $this->assertNotNull(PublicController::lookup($number));
    }

    public function test_service_restore_clears_invalidation_reactivates_tracking_and_is_idempotent(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner, ['status' => 'delivered', 'delivered_at' => '2026-12-13 10:00:00']);
        $number = $shipment->tracking_number;
        $row = TrackingNumber::where('number', $number)->firstOrFail();
        $svc = app(ShipmentInvalidationService::class);

        $svc->invalidate($shipment, 'Label voided', 'admin');
        $result = $svc->restore($number, 'telegram');

        $this->assertNotNull($result);
        $this->assertSame($shipment->id, $result->id);
        $shipment->refresh();
        $this->assertSame('label_created', $shipment->status);
        $this->assertNull($shipment->invalidated_at);
        $this->assertNull($shipment->invalidated_reason);
        $this->assertFalse($shipment->isInvalidated());
        // Proof date is preserved through invalidate + restore.
        $this->assertSame('2026-12-13 10:00', $shipment->delivered_at->format('Y-m-d H:i'));
        $row->refresh();
        $this->assertSame('assigned', $row->status);
        $this->assertNull($row->invalid_reason);
        $this->assertNull($row->invalidated_at);
        $audit = AuditLog::where('action', 'shipment.restored')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertSame('telegram', $audit->detailsArray()['by']);
        $this->assertSame($number, $audit->detailsArray()['tracking_number']);

        // Restoring again: no-op, no duplicate audit.
        $again = $svc->restore($number, 'admin');
        $this->assertSame($shipment->id, $again->id);
        $this->assertSame('label_created', $shipment->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'shipment.restored')->where('subject_id', $shipment->id)->count());

        // Restoring a delivered, never-invalidated shipment changes nothing.
        $delivered = $this->shipmentFor($owner, ['status' => 'delivered']);
        $out = $svc->restore($delivered, 'admin');
        $this->assertSame($delivered->id, $out->id);
        $this->assertSame('delivered', $delivered->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'shipment.restored')->where('subject_id', $delivered->id)->count());
    }

    public function test_service_unknown_numbers_return_null_and_long_reasons_are_bounded(): void
    {
        $svc = app(ShipmentInvalidationService::class);
        $missing = $this->nextTrackingNumber();

        $this->assertNull($svc->invalidate($missing, 'Nope', 'admin'));
        $this->assertNull($svc->restore($missing, 'admin'));
        $this->assertSame(0, AuditLog::whereIn('action', [
            'shipment.invalidated', 'tracking.invalidated', 'shipment.restored', 'tracking.reactivated',
        ])->count());

        $shipment = $this->shipmentFor($this->customer());
        $reason = str_repeat('r', 200);
        $svc->invalidate($shipment, $reason, 'admin');
        $shipment->refresh();

        // Full reason on the shipment + audit; tracking_numbers.invalid_reason is varchar(50).
        $this->assertSame(200, mb_strlen($shipment->invalidated_reason));
        $row = TrackingNumber::where('number', $shipment->tracking_number)->firstOrFail();
        $this->assertSame(50, mb_strlen($row->invalid_reason));
        $audit = AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertSame($reason, $audit->detailsArray()['reason']);
    }

    // ------------------------------------------------------------------
    // Admin HTTP invalidation / restore + guards
    // ------------------------------------------------------------------

    public function test_admin_can_invalidate_and_restore_a_shipment_over_http(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner, ['status' => 'delivered', 'delivered_at' => '2026-12-13 10:00:00']);
        $number = $shipment->tracking_number;
        $row = TrackingNumber::where('number', $number)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Customer requested void'])
            ->assertRedirect()->assertSessionHas('success');

        $shipment->refresh();
        $this->assertSame('cancelled', $shipment->status);
        $this->assertSame('Customer requested void', $shipment->invalidated_reason);
        $this->assertNotNull($shipment->invalidated_at);
        $this->assertNotNull($shipment->delivered_at, 'delivered_at must be kept on invalidation');
        $row->refresh();
        $this->assertSame('invalid', $row->status);
        $this->assertSame('Customer requested void', $row->invalid_reason);
        $this->assertNotNull($row->invalidated_at);

        $audit = AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertSame('admin', $audit->detailsArray()['by']);
        $this->assertSame('Customer requested void', $audit->detailsArray()['reason']);
        $this->assertSame($number, $audit->detailsArray()['tracking_number']);
        $this->assertSame($admin->id, $audit->user_id);

        // Invalidated state is unmistakable: badge + reason + Restore (no Invalidate form).
        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Tracking control')
            ->assertSee('Invalidated')
            ->assertSee('Customer requested void')
            ->assertSee('Restore tracking & shipment')
            ->assertSee(route('admin.shipments.restore', $shipment), false)
            ->assertDontSee('Invalidate tracking & shipment');

        // Repeat invalidation: no duplicate audit and the original reason stays.
        $this->actingAs($admin)->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Again'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->count());
        $this->assertSame('Customer requested void', $shipment->fresh()->invalidated_reason);

        $this->actingAs($admin)->post(route('admin.shipments.restore', $shipment))
            ->assertRedirect()->assertSessionHas('success');
        $shipment->refresh();
        $this->assertSame('label_created', $shipment->status);
        $this->assertNull($shipment->invalidated_at);
        $this->assertNull($shipment->invalidated_reason);
        $this->assertSame('assigned', $row->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'shipment.restored')->where('subject_id', $shipment->id)->count());

        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Tracking control')
            ->assertSee('Active')
            ->assertSee('Invalidate tracking & shipment')
            ->assertSee(route('admin.shipments.invalidate', $shipment), false)
            ->assertDontSee('Restore tracking & shipment');
    }

    public function test_invalidation_reason_is_validated(): void
    {
        $shipment = $this->shipmentFor($this->customer());
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.shipments.invalidate', $shipment), ['reason' => str_repeat('x', 300)])
            ->assertSessionHasErrors('reason');

        $shipment->refresh();
        $this->assertNull($shipment->invalidated_at);
        $this->assertSame('in_transit', $shipment->status);
        $this->assertSame(0, AuditLog::where('action', 'shipment.invalidated')->count());
    }

    public function test_invalidation_permissions_allow_staff_with_shipment_permission_and_reject_customers_and_guests(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner);
        $number = $shipment->tracking_number;

        // Customer: 403 on both actions.
        $this->actingAs($owner)->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Nope'])->assertForbidden();
        $this->actingAs($owner)->post(route('admin.shipments.restore', $shipment))->assertForbidden();
        $this->assertNull($shipment->fresh()->invalidated_at);

        // Guest: redirected to login, nothing changes.
        $this->app['auth']->forgetGuards();
        $this->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Nope'])->assertRedirect();
        $this->assertNull($shipment->fresh()->invalidated_at);
        $this->assertSame(0, AuditLog::where('action', 'shipment.invalidated')->count());

        // Officer holding shipments.status: allowed; the audit actor records the role.
        $officer = $this->admin('officer');
        $this->actingAs($officer)->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Officer void'])
            ->assertRedirect()->assertSessionHas('success');
        $shipment->refresh();
        $this->assertNotNull($shipment->invalidated_at);
        $this->assertSame('cancelled', $shipment->status);
        $audit = AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertSame('officer', $audit->detailsArray()['by']);
        $this->assertSame($officer->id, $audit->user_id);
        $this->assertSame('invalid', TrackingNumber::where('number', $number)->value('status'));

        $this->actingAs($officer)->post(route('admin.shipments.restore', $shipment))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('label_created', $shipment->fresh()->status);
        $this->assertNull($shipment->fresh()->invalidated_at);
    }

    // ------------------------------------------------------------------
    // Admin tracking-number list goes through the same service
    // ------------------------------------------------------------------

    public function test_tracking_number_list_invalidate_and_reactivate_sync_the_shipment(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner, ['status' => 'in_transit']);
        $number = $shipment->tracking_number;
        $row = TrackingNumber::where('number', $number)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.tracking.invalidate', $row), [
            'reason' => 'Label voided',
            'status' => 'void',
        ])->assertRedirect()->assertSessionHas('success');

        $row->refresh();
        $this->assertSame('void', $row->status);
        $this->assertSame('Label voided', $row->invalid_reason);
        $this->assertNotNull($row->invalidated_at);
        $shipment->refresh();
        $this->assertSame('cancelled', $shipment->status);
        $this->assertNotNull($shipment->invalidated_at);
        $this->assertSame('Label voided', $shipment->invalidated_reason);
        $audit = AuditLog::where('action', 'shipment.invalidated')->where('subject_id', $shipment->id)->firstOrFail();
        $this->assertSame('admin', $audit->detailsArray()['by']);
        $this->assertSame($number, $audit->detailsArray()['tracking_number']);

        // The list shows the invalid/void state + reason and the shipment Invalidated badge.
        $this->actingAs($admin)->get(route('admin.tracking.index'))
            ->assertOk()
            ->assertSee($number)
            ->assertSee('Label voided')
            ->assertSee('Invalidated')
            ->assertSee('Void');

        // Reactivate stays super_admin-only (existing list behaviour).
        $this->actingAs($admin)->post(route('admin.tracking.reactivate', $row))->assertForbidden();
        $this->assertSame('void', $row->fresh()->status);
        $this->assertNotNull($shipment->fresh()->invalidated_at);

        $superAdmin = $this->admin('super_admin');
        $this->actingAs($superAdmin)->post(route('admin.tracking.reactivate', $row))
            ->assertRedirect()->assertSessionHas('success');

        $row->refresh();
        $this->assertSame('assigned', $row->status);
        $this->assertNull($row->invalid_reason);
        $this->assertNull($row->invalidated_at);
        $shipment->refresh();
        $this->assertSame('label_created', $shipment->status);
        $this->assertNull($shipment->invalidated_at);
        $this->assertNull($shipment->invalidated_reason);
        $this->assertSame(1, AuditLog::where('action', 'shipment.restored')->where('subject_id', $shipment->id)->count());
    }

    public function test_tracking_number_list_invalidates_a_pool_number_and_reactivates_it(): void
    {
        $admin = $this->admin();
        $number = $this->nextTrackingNumber();
        $row = TrackingNumber::create(['number' => $number, 'format' => '12', 'status' => 'available']);

        $this->actingAs($admin)->post(route('admin.tracking.invalidate', $row), [
            'reason' => 'Pool cleanup',
            'status' => 'invalid',
        ])->assertRedirect()->assertSessionHas('success');

        $row->refresh();
        $this->assertSame('invalid', $row->status);
        $this->assertSame('Pool cleanup', $row->invalid_reason);
        $this->assertNull($row->shipment_id);
        $this->assertSame(1, AuditLog::where('action', 'tracking.invalidated')->where('subject_id', $row->id)->count());

        $superAdmin = $this->admin('super_admin');
        $this->actingAs($superAdmin)->post(route('admin.tracking.reactivate', $row))
            ->assertRedirect()->assertSessionHas('success');

        $row->refresh();
        $this->assertSame('available', $row->status);
        $this->assertNull($row->invalid_reason);
        $this->assertNull($row->invalidated_at);
        $this->assertSame(1, AuditLog::where('action', 'tracking.reactivated')->where('subject_id', $row->id)->count());
    }

    // ------------------------------------------------------------------
    // Public tracking + public POD hiding (end to end)
    // ------------------------------------------------------------------

    public function test_public_tracking_and_public_pod_are_hidden_while_invalidated(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner, ['status' => 'delivered', 'delivered_at' => '2026-12-13 10:00:00']);
        $number = $shipment->tracking_number;

        $this->podUpdate($shipment, [
            'photo' => UploadedFile::fake()->image('proof.jpg', 100, 80),
            'pod_by' => 'Receiver',
        ], $admin)->assertSessionHas('success');

        $this->assertNotNull(PublicController::lookup($number));
        $this->get(route('portal.track.pod', ['tracking' => $number, 'kind' => 'photo']))->assertOk();

        $this->actingAs($admin)->post(route('admin.shipments.invalidate', $shipment), ['reason' => 'Fraud check'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertNull(PublicController::lookup($number));
        $this->get(route('portal.track.pod', ['tracking' => $number, 'kind' => 'photo']))->assertNotFound();

        $this->actingAs($admin)->post(route('admin.shipments.restore', $shipment))
            ->assertRedirect()->assertSessionHas('success');

        // Tracking is visible again; POD files survived the invalidation cycle.
        $this->assertNotNull(PublicController::lookup($number));
        $shipment->refresh();
        $this->assertSame('label_created', $shipment->status);
        $this->assertNull($shipment->invalidated_at);
        Storage::disk('local')->assertExists($shipment->pod_photo_path);
        // Restore returns the shipment to Label Created, so the public POD link
        // (Delivered-only) stays 404 until the shipment is marked Delivered again.
        $this->get(route('portal.track.pod', ['tracking' => $number, 'kind' => 'photo']))->assertNotFound();
    }
}

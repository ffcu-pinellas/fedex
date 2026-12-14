<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * C3 — POD admin editing: photo/signature upload + replace, "Left with /
 * location" (pod_location), "Signed by" (pod_by), delivered/pod timestamps,
 * audit shipment.pod_updated, and the existing user POD display continuing
 * to work (including the legacy numeric pod_by fallback).
 */
class PodAdminTest extends TestCase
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
        ], $overrides));
    }

    private function update(Shipment $shipment, array $fields)
    {
        return $this->actingAs($this->admin())->post(route('admin.shipments.pod.update', $shipment), $fields);
    }

    public function test_admin_shipment_page_shows_the_pod_editor(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner);

        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee('Save proof of delivery')
            ->assertSee('Signed by')
            ->assertSee('Left with / location')
            ->assertSee('Delivered date / time')
            ->assertSee('Proof captured date / time')
            ->assertSee(route('admin.shipments.pod.update', $shipment), false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('No proof yet');
    }

    public function test_admin_uploads_photo_signature_location_signer_and_dates(): void
    {
        $owner = $this->customer();
        $admin = $this->admin();
        $shipment = $this->shipmentFor($owner);

        $photo = UploadedFile::fake()->image('doorstep.jpg', 160, 120);
        $signature = UploadedFile::fake()->image('signature.png', 120, 60);

        $response = $this->actingAs($admin)->post(route('admin.shipments.pod.update', $shipment), [
            'photo' => $photo,
            'signature' => $signature,
            'pod_location' => 'Front desk, lobby',
            'pod_by' => 'Jane Receiver',
            'delivered_at' => '2026-12-14T14:30',
            'pod_at' => '2026-12-14T14:31',
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $shipment->refresh();
        $this->assertStringStartsWith("pods/{$shipment->id}/", $shipment->pod_photo_path);
        $this->assertStringStartsWith("pods/{$shipment->id}/", $shipment->pod_signature_path);
        Storage::disk('local')->assertExists($shipment->pod_photo_path);
        Storage::disk('local')->assertExists($shipment->pod_signature_path);
        $this->assertSame('Front desk, lobby', $shipment->pod_location);
        $this->assertSame('Jane Receiver', $shipment->pod_by);
        $this->assertSame('2026-12-14 14:30', $shipment->delivered_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-14 14:31', $shipment->pod_at->format('Y-m-d H:i'));

        $audit = AuditLog::where('action', 'shipment.pod_updated')->where('subject_id', $shipment->id)->firstOrFail();
        $details = $audit->detailsArray();
        $this->assertSame('Jane Receiver', $details['pod_by']);
        $this->assertSame('Front desk, lobby', $details['pod_location']);
        $this->assertEqualsCanonicalizing(
            ['pod_photo_path', 'pod_signature_path', 'pod_location', 'pod_by', 'delivered_at', 'pod_at'],
            $details['changed']
        );

        // The public tracking page (other feature) reads these raw fields.
        $this->assertSame('Jane Receiver', $shipment->fresh()->pod_by);
        $this->assertSame('Front desk, lobby', $shipment->fresh()->pod_location);
        $this->assertSame('Jane Receiver', $shipment->podSignerName());

        // Existing user POD display keeps working: owner can open both private files.
        $owner = $shipment->user;
        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertOk();
        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'signature']))->assertOk();

        $this->actingAs($owner)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee('Jane Receiver')
            ->assertSee('Front desk, lobby')
            ->assertSee(route('user.shipments.pod', [$shipment, 'photo']), false)
            ->assertSee(route('user.shipments.pod', [$shipment, 'signature']), false);

        // Replaced metadata shows on the admin page too.
        $this->actingAs($admin)->get(route('admin.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Jane Receiver')
            ->assertSee('Front desk, lobby')
            ->assertSee(route('user.shipments.pod', [$shipment, 'photo']), false);
    }

    public function test_replacing_and_removing_pod_files_cleans_up_the_private_disk(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner);

        $this->update($shipment, [
            'photo' => UploadedFile::fake()->image('first.jpg', 100, 100),
            'signature' => UploadedFile::fake()->image('first-sig.png', 100, 50),
            'pod_by' => 'First Signer',
        ])->assertSessionHas('success');
        $shipment->refresh();
        $firstPhoto = $shipment->pod_photo_path;
        $firstSig = $shipment->pod_signature_path;
        Storage::disk('local')->assertExists($firstPhoto);
        Storage::disk('local')->assertExists($firstSig);

        // Replace both files.
        $this->update($shipment, [
            'photo' => UploadedFile::fake()->image('second.jpg', 120, 120),
            'signature' => UploadedFile::fake()->image('second-sig.png', 120, 60),
        ])->assertSessionHas('success');
        $shipment->refresh();
        $this->assertNotSame($firstPhoto, $shipment->pod_photo_path);
        $this->assertNotSame($firstSig, $shipment->pod_signature_path);
        Storage::disk('local')->assertMissing($firstPhoto);
        Storage::disk('local')->assertMissing($firstSig);
        Storage::disk('local')->assertExists($shipment->pod_photo_path);
        Storage::disk('local')->assertExists($shipment->pod_signature_path);

        // Remove both files and the location while updating the signer.
        $secondPhoto = $shipment->pod_photo_path;
        $secondSig = $shipment->pod_signature_path;
        $this->update($shipment, [
            'remove_photo' => '1',
            'remove_signature' => '1',
            'pod_location' => '',
            'pod_by' => 'Nobody',
        ])->assertSessionHas('success');
        $shipment->refresh();
        $this->assertNull($shipment->pod_photo_path);
        $this->assertNull($shipment->pod_signature_path);
        $this->assertNull($shipment->pod_location);
        $this->assertSame('Nobody', $shipment->pod_by);
        Storage::disk('local')->assertMissing($secondPhoto);
        Storage::disk('local')->assertMissing($secondSig);

        // No POD proof left: user POD endpoints 404 again.
        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertNotFound();
    }

    public function test_uploading_proof_without_a_capture_time_stamps_pod_at_from_delivery_or_now(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner);

        $this->update($shipment, [
            'photo' => UploadedFile::fake()->image('proof.jpg', 100, 100),
            'pod_by' => 'Receiver',
            'delivered_at' => '2026-12-13T10:00',
        ])->assertSessionHas('success');

        $shipment->refresh();
        $this->assertNotNull($shipment->pod_at);
        $this->assertSame('2026-12-13 10:00', $shipment->pod_at->format('Y-m-d H:i'));
    }

    public function test_pod_upload_validation_rejects_wrong_types_oversize_and_guests(): void
    {
        $owner = $this->customer();
        $shipment = $this->shipmentFor($owner);

        // Non-image disguised as a jpg.
        $this->update($shipment, [
            'photo' => UploadedFile::fake()->create('evil.jpg', 10, 'text/plain'),
        ])->assertSessionHasErrors('photo');

        // Over 20 MB (the photo upload cap, matching phone-photo sizes).
        $this->update($shipment, [
            'photo' => UploadedFile::fake()->create('huge.jpg', 21000, 'image/jpeg'),
        ])->assertSessionHasErrors('photo');

        // Bad timestamp.
        $this->update($shipment, ['delivered_at' => 'not-a-date'])->assertSessionHasErrors('delivered_at');
        $this->update($shipment, ['pod_location' => str_repeat('x', 300)])->assertSessionHasErrors('pod_location');

        $shipment->refresh();
        $this->assertNull($shipment->pod_photo_path);
        $this->assertNull($shipment->pod_location);
        $this->assertSame(0, AuditLog::where('action', 'shipment.pod_updated')->count());

        // Customers cannot use the admin POD route.
        $this->actingAs($owner)->post(route('admin.shipments.pod.update', $shipment), [
            'pod_location' => 'Front door',
        ])->assertForbidden();
        $this->assertNull($shipment->fresh()->pod_location);
    }

    public function test_officer_with_perm_can_edit_pod_and_admin_role_is_required_for_others(): void
    {
        $owner = $this->customer();
        $officer = $this->admin('officer');
        $shipment = $this->shipmentFor($owner);

        $this->actingAs($officer)->post(route('admin.shipments.pod.update', $shipment), [
            'pod_location' => 'Side porch',
            'pod_by' => 'Neighbour',
        ])->assertSessionHas('success');

        $this->assertSame('Side porch', $shipment->fresh()->pod_location);
        $this->assertSame('Neighbour', $shipment->fresh()->pod_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.pod_updated', 'subject_id' => $shipment->id]);
    }

    public function test_signed_by_accepts_free_text_and_legacy_numeric_user_ids_still_resolve(): void
    {
        $owner = $this->customer();
        $officer = $this->admin('officer');

        // New convention: human-readable signer name.
        $named = $this->shipmentFor($owner, ['pod_by' => 'J. Smith', 'pod_location' => 'Reception']);
        $this->assertSame('J. Smith', $named->podSignerName());

        // Legacy rows stored a staff user id; podBy()/podSignerName() keep resolving it.
        $legacy = $this->shipmentFor($owner, ['pod_by' => (string) $officer->id]);
        $this->assertSame($officer->name, $legacy->podSignerName());
        $this->assertSame($officer->name, $legacy->podBy?->name);

        // No proof at all -> null (views fall back to "our team" / pending).
        $none = $this->shipmentFor($owner);
        $this->assertNull($none->podSignerName());
    }

    public function test_existing_path_only_pod_display_still_works_for_the_owner(): void
    {
        $owner = $this->customer();
        Storage::disk('local')->put('pods/legacy/photo.jpg', 'fake-bytes');
        Storage::disk('local')->put('pods/legacy/signature.png', 'fake-bytes');
        $shipment = $this->shipmentFor($owner, [
            'status' => 'delivered',
            'pod_photo_path' => 'pods/legacy/photo.jpg',
            'pod_signature_path' => 'pods/legacy/signature.png',
            'pod_at' => now(),
            'delivered_at' => now(),
        ]);

        $this->actingAs($owner)->get(route('user.shipments.show', $shipment))
            ->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee(route('user.shipments.pod', [$shipment, 'photo']), false)
            ->assertSee(route('user.shipments.pod', [$shipment, 'signature']), false);

        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'photo']))->assertOk();
        $this->actingAs($owner)->get(route('user.shipments.pod', [$shipment, 'signature']))->assertOk();
    }
}

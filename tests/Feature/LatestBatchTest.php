<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BackupService;
use App\Services\ImageThumbnailService;
use App\Services\MailerService;
use App\Services\PdfLabelService;
use App\Services\PermissionService;
use App\Services\ShipmentService;
use App\Services\StorageHousekeepingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Latest batch: DB-disk backups (hex-safe stored_files dump, no recursive
 * backups), ~800px WebP thumbnails + ?thumb=1 serving, admin system health
 * + smoke checklist, stored_files orphan purge, address normalization,
 * multi-piece shipments/labels, notification filters/presets/digest.
 */
class LatestBatchTest extends TestCase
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
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::setValue('mail_queue_enabled', '1', 'bool', 'mail');
        Setting::setValue('backup_keep', '20', 'number', 'backup');
        Setting::flushCache();
        app(PermissionService::class)->seedCatalogue();
        app(PermissionService::class)->grant('admin', 'backup.manage');
        app(PermissionService::class)->flush();
        app()->setLocale('en');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'is_active' => true]);
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge(['role' => 'user', 'is_active' => true], $overrides));
    }

    private function bigPngBytes(int $w = 1200, int $h = 100): string
    {
        $img = imagecreatetruecolor($w, $h);
        $color = imagecolorallocate($img, 77, 20, 140);
        imagefilledrectangle($img, 0, 0, $w, $h, $color);
        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return (string) $bytes;
    }

    public function test_backup_archive_lives_on_db_disk_and_dump_is_hex_safe_and_excludes_prior_backups(): void
    {
        $this->customer();
        Storage::disk('local')->put('pods/1/blob.bin', "a\0b\xff\xfe c");

        $svc = app(BackupService::class);
        $archive = $svc->createEncryptedArchive();
        $this->assertArrayHasKey('disk_path', $archive);
        Storage::disk('local')->assertExists($archive['disk_path']);
        $this->assertStringStartsWith(BackupService::ARCHIVE_MAGIC, (string) $svc->readContents($archive['name']));
        $this->assertSame($archive['size'], strlen((string) $svc->readContents($archive['name'])));

        $result = $svc->restoreTest();
        $this->assertTrue($result['ok'], (string) ($result['message'] ?? ''));

        // Dump: stored_files contents are hex literals; prior backups excluded.
        $m = new \ReflectionMethod($svc, 'buildDump');
        $m->setAccessible(true);
        [$sql] = $m->invoke($svc);
        $hex = bin2hex("a\0b\xff\xfe c");
        $this->assertStringContainsString("X'{$hex}'", $sql);
        $this->assertStringNotContainsString('backups/' . $archive['name'], $sql);

        // Download route serves the DB-disk archive.
        $this->actingAs($this->admin())->get(route('admin.backups.download', $archive['name']))
            ->assertOk()->assertDownload($archive['name']);
    }

    public function test_thumbnail_generation_and_thumb_serving(): void
    {
        $owner = $this->customer();
        $shipment = Shipment::create([
            'tracking_number' => '281397569145',
            'user_id' => $owner->id,
            'status' => 'delivered',
            'sender_name' => 'Sender',
            'recipient_name' => 'Recipient',
            'pod_photo_path' => 'pods/1/big.png',
        ]);
        Storage::disk('local')->put('pods/1/big.png', $this->bigPngBytes());

        $thumbs = app(ImageThumbnailService::class);
        $thumbPath = $thumbs->makeForPath('pods/1/big.png');
        $this->assertSame('pods/1/big_thumb.webp', $thumbPath);
        Storage::disk('local')->assertExists('pods/1/big_thumb.webp');
        $thumbBytes = (string) Storage::disk('local')->get('pods/1/big_thumb.webp');
        $this->assertStringStartsWith('RIFF', $thumbBytes);
        $img = imagecreatefromstring($thumbBytes);
        $this->assertNotFalse($img);
        $this->assertSame(800, imagesx($img));
        imagedestroy($img);

        $resp = $this->get(route('portal.track.pod', ['tracking' => '281397569145', 'kind' => 'photo']) . '?thumb=1');
        $resp->assertOk();
        $this->assertStringContainsString('webp', (string) $resp->headers->get('Content-Type'));

        // Without ?thumb=1 the original is served; ?download=1 always original.
        $orig = $this->get(route('portal.track.pod', ['tracking' => '281397569145', 'kind' => 'photo']));
        $orig->assertOk();
        $this->assertStringNotContainsString('webp', (string) $orig->headers->get('Content-Type'));
        $dl = $this->get(route('portal.track.pod', ['tracking' => '281397569145', 'kind' => 'photo']) . '?thumb=1&download=1');
        $dl->assertOk();
        $this->assertStringContainsString('attachment', (string) $dl->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('webp', (string) $dl->headers->get('Content-Type'));
    }

    public function test_system_health_page_smoke_checklist_and_storage_actions(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        $this->actingAs($admin)->get(route('admin.system-health.index'))
            ->assertOk()
            ->assertSee('System health')
            ->assertSee('Device smoke tests')
            ->assertSee('Stored files');

        $this->actingAs($customer)->get(route('admin.system-health.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.system-health.smoke-mark'), ['key' => 'passkey_register'])
            ->assertRedirect()->assertSessionHas('success');
        $stored = json_decode((string) Setting::getValue('device_smoke_tests', '[]'), true);
        $this->assertNotEmpty(array_filter((array) $stored, fn ($r) => ($r['key'] ?? '') === 'passkey_register' && ($r['status'] ?? '') === 'passed'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'security.device_test_marked']);

        $this->actingAs($admin)->get(route('admin.system-health.index'))->assertSee('Passed');
    }

    public function test_orphan_purge_keeps_referenced_and_backups(): void
    {
        $owner = $this->customer();
        Shipment::create([
            'tracking_number' => '111000111000',
            'user_id' => $owner->id,
            'status' => 'delivered',
            'sender_name' => 'S',
            'recipient_name' => 'R',
            'pod_photo_path' => 'pods/9/keep.jpg',
        ]);
        Storage::disk('local')->put('pods/9/keep.jpg', 'keep-bytes');
        Storage::disk('local')->put('pods/9/orphan.jpg', 'orphan-bytes');
        Storage::disk('local')->put('backups/fedex-backup-20990101-000000.zip.enc', 'archive-bytes');

        $deleted = app(StorageHousekeepingService::class)->purgeOrphans(0);
        $this->assertSame(1, $deleted);
        Storage::disk('local')->assertExists('pods/9/keep.jpg');
        Storage::disk('local')->assertMissing('pods/9/orphan.jpg');
        Storage::disk('local')->assertExists('backups/fedex-backup-20990101-000000.zip.enc');
        $this->assertNotNull(StoredFile::where('path', 'pods/9/keep.jpg')->first());
    }

    public function test_multi_piece_shipment_normalizes_addresses_and_labels_per_piece(): void
    {
        $owner = $this->customer();
        $service = Service::create([
            'code' => 'PO', 'name' => 'FedEx Priority Overnight', 'base_rate' => 10, 'per_kg_rate' => 2,
            'estimated_days' => 1, 'tracking_format' => '12', 'is_active' => true, 'sort_order' => 1,
        ]);

        $shipment = ShipmentService::createShipment([
            'sender_name' => '  Alice   Sender ',
            'sender_address' => ' 1   Main   St ',
            'sender_city' => '  Dover ',
            'sender_state' => 'de',
            'sender_postal' => '199521234',
            'sender_country' => 'us',
            'recipient_name' => 'Bob',
            'recipient_address' => '2 Oak Ave',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_postal' => '19952',
            'recipient_country' => 'US',
            'weight_kg' => 99,
            'package_details' => [
                ['weight' => 1.5, 'length' => 10, 'width' => 10, 'height' => 10],
                ['weight' => 2.5, 'length' => 20, 'width' => 20, 'height' => 20],
            ],
        ], $owner, null, $service, $owner);

        $this->assertSame('Alice Sender', $shipment->sender_name);
        $this->assertSame('1 Main St', $shipment->sender_address);
        $this->assertSame('DE', $shipment->sender_state);
        $this->assertSame('19952-1234', $shipment->sender_postal);
        $this->assertSame(2, $shipment->packages);
        $this->assertSame(2, $shipment->pieceCount());
        $this->assertEquals(4.0, (float) $shipment->weight_kg);
        $this->assertSame(2.5, $shipment->piece(2)['weight']);

        $pdf = app(PdfLabelService::class)->labelPdfMulti($shipment);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);

        $inflated = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $matches);
        foreach ($matches[1] as $stream) {
            $decoded = @gzuncompress($stream);
            if (is_string($decoded)) {
                $inflated .= $decoded;
            }
        }
        $this->assertStringContainsString('PKG 1/2', $inflated);
        $this->assertStringContainsString('PKG 2/2', $inflated);

        // ?piece=2 serves that piece only.
        $this->actingAs($owner)->get(route('portal.shipments.label', $shipment) . '?piece=2')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_notification_filters_presets_and_digest_prefs(): void
    {
        $user = $this->customer();
        UserNotification::create(['user_id' => $user->id, 'type' => 'delivered', 'title' => 'Delivered unread', 'read_at' => null]);
        UserNotification::create(['user_id' => $user->id, 'type' => 'delivered', 'title' => 'Delivered read', 'read_at' => now()]);
        UserNotification::create(['user_id' => $user->id, 'type' => 'exception', 'title' => 'Exception happened', 'read_at' => null]);
        UserNotification::create(['user_id' => $user->id, 'type' => 'status_changed', 'title' => 'Status changed', 'read_at' => null]);

        $this->actingAs($user)->get(route('portal.notifications.index', ['type' => 'delivered', 'unread' => '1']))
            ->assertOk()->assertSee('Delivered unread')->assertDontSee('Exception happened')->assertDontSee('Delivered read');

        $this->actingAs($user)->get(route('portal.notifications.index', ['preset' => 'important']))
            ->assertOk()->assertSee('Exception happened')->assertDontSee('Status changed');

        $this->actingAs($user)->get(route('portal.notifications.index', ['preset' => 'quiet']))
            ->assertOk()->assertSee('Delivered unread')->assertDontSee('Exception happened');

        $this->actingAs($user)->post(route('portal.notifications.prefs'), ['email_digest_frequency' => 'daily'])
            ->assertRedirect();
        $this->assertSame('daily', $user->fresh()->notificationPrefs()['email_digest_frequency']);
    }

    public function test_mail_digest_holds_recent_queued_mail_until_old_enough(): void
    {
        $user = $this->customer(['email' => 'digest@example.com']);
        $user->forceFill(['notification_prefs' => ['email_digest_frequency' => 'daily']])->save();

        $log = EmailLog::create([
            'template_code' => 'status_changed',
            'recipient' => 'digest@example.com',
            'subject' => 'Status update',
            'status' => 'queued',
        ]);
        $log->forceFill(['body_html' => '<p>hi</p>'])->save();

        $mailer = app(MailerService::class);
        $this->assertSame(0, $mailer->drainQueue(50));
        $this->assertSame('queued', $log->fresh()->status);

        $log->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->assertGreaterThanOrEqual(1, $mailer->drainQueue(50));
        $this->assertNotSame('queued', $log->fresh()->status);
    }
}

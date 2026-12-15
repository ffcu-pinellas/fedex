<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BackupRun;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\BackupService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * G8 — backup confidence: encrypted archive (not plaintext, passphrase never
 * leaked), backup_runs recording, restore test (decrypt + HMAC/SHA-256 + row
 * counts, no live DB overwrite), status cards, missed-backup warning, legacy
 * download still working, Telegram only receives the encrypted archive.
 */
class BackupConfidenceTest extends TestCase
{
    use RefreshDatabase;

    /** @var string[] files that existed before the test (so we only clean up our own) */
    private array $baselineBackups = [];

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
        Setting::setValue('backup_keep', '20', 'number', 'backup');
        Setting::flushCache();
        app(PermissionService::class)->seedCatalogue();
        // Backups are permission-gated (perm:backup.manage): super_admin always
        // passes; admin needs the permission. Grant it so the admin role can be
        // exercised; officers/customers stay blocked.
        app(PermissionService::class)->grant('admin', 'backup.manage');
        app(PermissionService::class)->flush();
        app()->setLocale('en');

        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->baselineBackups = glob($dir . DIRECTORY_SEPARATOR . '*') ?: [];
    }

    protected function tearDown(): void
    {
        $dir = storage_path('app/backups');
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (! in_array($file, $this->baselineBackups, true) && is_file($file)) {
                @unlink($file);
            }
        }
        Setting::flushCache();
        parent::tearDown();
    }

    private function admin(string $role = 'admin'): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'email' => 'secret.customer@example.com',
        ], $overrides));
    }

    private function shipmentFor(User $owner, array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => '999888777666',
            'user_id' => $owner->id,
            'status' => 'in_transit',
            'sender_name' => 'Sender',
            'recipient_name' => 'Recipient',
        ], $overrides));
    }

    // ------------------------------------------------------------------

    public function test_run_backup_now_creates_encrypted_archive_and_records_a_run(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);

        $response = $this->actingAs($admin)->post(route('admin.backups.trigger'));
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $run = BackupRun::firstOrFail();
        $this->assertTrue($run->encrypted);
        $this->assertStringEndsWith('.zip.enc', $run->filename);
        $this->assertStringStartsWith('fedex-backup-', $run->filename);
        $this->assertGreaterThan(0, $run->size);
        $this->assertSame(1, $run->customers_count);
        $this->assertSame(1, $run->shipments_count);
        $this->assertGreaterThan(5, $run->tables_count);
        $this->assertSame('manual', $run->source);
        $this->assertSame($admin->id, $run->created_by);

        $path = storage_path('app/backups/' . $run->filename);
        $this->assertFileExists($path);
        $this->assertSame($run->size, filesize($path));

        // The archive must be encrypted, not a plaintext dump / zip / SQL.
        $bytes = (string) file_get_contents($path);
        $this->assertStringStartsWith(BackupService::ARCHIVE_MAGIC, $bytes);
        $this->assertStringNotContainsString('INSERT INTO', $bytes);
        $this->assertStringNotContainsString('CREATE TABLE', $bytes);
        $this->assertStringNotContainsString('secret.customer@example.com', $bytes);
        $this->assertStringNotContainsString('999888777666', $bytes);
        $this->assertStringNotContainsString('manifest.json', $bytes);
        $this->assertStringNotContainsString('SQLite format', $bytes);
        $this->assertStringNotContainsString('database.sql', $bytes);

        // Passphrase exists, is strong, is not in the HTTP response/flash, and is stored once.
        $passphrase = (string) Setting::getValue('backup_passphrase');
        $this->assertNotSame('', $passphrase);
        $this->assertStringStartsWith('fdx-', $passphrase);
        $this->assertGreaterThanOrEqual(40, strlen($passphrase));
        $this->assertStringNotContainsString($passphrase, (string) session('success'));
        $this->assertSame($passphrase, app(BackupService::class)->passphrase());

        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.created']);
        $audit = AuditLog::where('action', 'backup.created')->firstOrFail();
        $this->assertSame($run->filename, $audit->detailsArray()['file']);
        $this->assertTrue($audit->detailsArray()['encrypted']);
        $this->assertStringNotContainsString($passphrase, (string) $audit->details);
    }

    public function test_restore_test_decrypts_verifies_integrity_and_row_counts_without_overwriting_live_db(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $shipment = $this->shipmentFor($customer);

        $archive = app(BackupService::class)->createEncryptedArchive();
        $this->assertArrayHasKey('path', $archive);
        $this->assertArrayHasKey('name', $archive);
        $this->assertArrayHasKey('size', $archive);
        $this->assertFileExists($archive['path']);
        $this->assertSame(filesize($archive['path']), $archive['size']);

        // Mutate the live DB after the backup: the dump counts must stay at backup-time values.
        $newCustomer = $this->customer(['email' => 'new.after.backup@example.com']);
        $newShipment = $this->shipmentFor($newCustomer, ['tracking_number' => '111222333444']);
        $beforeCounts = app(BackupService::class)->liveCounts();
        $beforeCustomerName = $customer->fresh()->name;

        // Direct service call (no auth): still succeeds and records the result.
        $result = app(BackupService::class)->restoreTest();
        $this->assertTrue($result['ok'], (string) ($result['message'] ?? ''));
        $this->assertSame($archive['name'], $result['archive']);
        $this->assertTrue($result['integrity']['magic']);
        $this->assertTrue($result['integrity']['hmac']);
        $this->assertTrue($result['integrity']['decrypt']);
        $this->assertTrue($result['integrity']['zip']);
        $this->assertTrue($result['integrity']['sha256']);
        // Backup-time counts: 2 users (admin + customer), 1 shipment. Live now: 3 users, 2 shipments.
        $this->assertSame(2, $result['dump_counts']['users']);
        $this->assertSame(1, $result['dump_counts']['shipments']);
        $this->assertSame(2, $result['manifest']['counts']['users']);
        $this->assertSame(1, $result['manifest']['counts']['shipments']);
        $this->assertFalse($result['live_matches']);
        $this->assertSame(3, $result['live_counts']['users']);
        $this->assertSame(2, $result['live_counts']['shipments']);

        // Live DB was not overwritten or modified.
        $this->assertSame($beforeCounts, app(BackupService::class)->liveCounts());
        $this->assertSame(3, User::count());
        $this->assertSame(2, Shipment::count());
        $this->assertSame($beforeCustomerName, $customer->fresh()->name);
        $this->assertNotNull($shipment->fresh());
        $this->assertNotNull($newShipment->fresh());

        // Settings record the test (the service writes them even without auth).
        $this->assertNotNull(Setting::getValue('backup_last_restore_test_at'));
        $this->assertStringStartsWith('passed', (string) Setting::getValue('backup_last_restore_status'));

        // HTTP path also works, flashes success and writes the audit entry.
        $this->actingAs($admin)->post(route('admin.backups.restore-test'))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertStringStartsWith('passed', (string) Setting::getValue('backup_last_restore_status'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.restore_tested']);
    }

    public function test_restore_test_does_not_fail_when_live_db_still_matches_the_backup(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->shipmentFor($customer);
        app(BackupService::class)->createEncryptedArchive();

        $result = app(BackupService::class)->restoreTest();
        $this->assertTrue($result['ok']);
        $this->assertTrue($result['live_matches']);
        $this->assertStringContainsString('Row counts match the live database', $result['message']);
        $this->assertStringStartsWith('passed', (string) Setting::getValue('backup_last_restore_status'));
    }

    public function test_tampered_archive_and_wrong_passphrase_fail_the_restore_test(): void
    {
        $this->admin();
        $customer = $this->customer();
        $this->shipmentFor($customer);
        $archive = app(BackupService::class)->createEncryptedArchive();

        // Tamper with a ciphertext byte -> HMAC check must fail.
        $this->assertArrayHasKey('disk_path', $archive);
        $bytes = (string) \Illuminate\Support\Facades\Storage::disk('local')->get($archive['disk_path']);
        $last = strlen($bytes) - 1;
        $bytes[$last] = chr(ord($bytes[$last]) ^ 0xFF);
        \Illuminate\Support\Facades\Storage::disk('local')->put($archive['disk_path'], $bytes);
        if (is_file($archive['path'])) {
            file_put_contents($archive['path'], $bytes);
        }

        $failed = app(BackupService::class)->restoreTest();
        $this->assertFalse($failed['ok']);
        $this->assertFalse($failed['integrity']['hmac']);
        $this->assertFalse($failed['integrity']['decrypt']);
        $this->assertStringContainsString('Integrity check failed', $failed['message']);
        $this->assertStringStartsWith('failed:', (string) Setting::getValue('backup_last_restore_status'));
        $this->assertNotNull(Setting::getValue('backup_last_restore_test_at'));
        $this->assertSame(2, User::count()); // admin + customer; live DB untouched

        // Fresh archive + wrong passphrase -> also fails, without touching live data.
        $fresh = app(BackupService::class)->createEncryptedArchive();
        $real = (string) Setting::getValue('backup_passphrase');
        Setting::setValue('backup_passphrase', 'not-the-right-passphrase', 'secret', 'backup');
        Setting::flushCache();
        $wrong = app(BackupService::class)->restoreTest();
        $this->assertFalse($wrong['ok']);
        $this->assertSame($fresh['name'], $wrong['archive']);
        $this->assertStringStartsWith('failed:', (string) Setting::getValue('backup_last_restore_status'));

        // Restoring the real passphrase makes the fresh archive test pass again.
        Setting::setValue('backup_passphrase', $real, 'secret', 'backup');
        Setting::flushCache();
        $ok = app(BackupService::class)->restoreTest();
        $this->assertTrue($ok['ok'], (string) ($ok['message'] ?? ''));
        $this->assertStringStartsWith('passed', (string) Setting::getValue('backup_last_restore_status'));
    }

    public function test_status_reports_missed_backup_warning_and_download_permissions(): void
    {
        $admin = $this->admin();
        $officer = $this->admin('officer');
        $customer = $this->customer();
        $svc = app(BackupService::class);

        // No backups at all -> missed warning.
        $this->actingAs($admin);
        $status = $svc->status();
        $this->assertNull($status['last_backup']);
        $this->assertTrue($status['missed']);
        $this->assertTrue($status['can_download']);
        $this->assertSame('backup.manage', $status['download_permission']);
        $this->assertSame(['super_admin', 'admin'], $status['download_roles']);
        $this->assertNotEmpty($status['passphrase']);

        // Old run (27h) -> still missed; fresh run -> not missed.
        $old = BackupRun::create([
            'filename' => 'fedex-backup-20261213-000000.zip.enc',
            'size' => 123, 'encrypted' => true, 'customers_count' => 1, 'shipments_count' => 1,
            'tables_count' => 10, 'source' => 'scheduled', 'created_by' => $admin->id,
        ]);
        $old->forceFill(['created_at' => now()->subHours(27)])->save();
        $status = $svc->status();
        $this->assertTrue($status['missed']);
        $this->assertNotNull($status['last_backup']);
        $this->assertEqualsWithDelta(27.0, $status['age_hours'], 0.2);
        $this->assertSame(1, $status['last_backup']['customers']);
        $this->assertSame('scheduled', $status['last_backup']['source']);

        app(BackupService::class)->createEncryptedArchive();
        $status = $svc->status();
        $this->assertFalse($status['missed']);
        $this->assertLessThan(1.0, $status['age_hours']);
        $this->assertStringEndsWith('.zip.enc', $status['last_backup']['name']);
        $this->assertTrue($status['last_backup']['file_exists']);

        // Download permission: admins only (customer/officer falsy).
        $this->actingAs($customer);
        $this->assertFalse($svc->status()['can_download']);
        $this->actingAs($officer);
        $this->assertFalse($svc->status()['can_download']);
        $this->actingAs($admin);
        $this->assertTrue($svc->status()['can_download']);
    }

    public function test_admin_backups_page_shows_status_cards_passphrase_and_warnings(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $officer = $this->admin('officer');

        // No backups: missed warning + "no backup yet", but still shows the passphrase.
        $this->actingAs($admin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Backups &amp; recovery', false)
            ->assertSee('Last backup')
            ->assertSee('What it contains')
            ->assertSee('Last restore test')
            ->assertSee('Who can download')
            ->assertSee('Admins only')
            ->assertSee('No backup yet')
            ->assertSee('Missed backup warning')
            ->assertSee('Run backup now')
            ->assertSee('Run restore test')
            ->assertSee('Recovery passphrase')
            ->assertSee((string) Setting::getValue('backup_passphrase'))
            ->assertSee('Telegram only ever receives the encrypted archive')
            ->assertSee('super_admin, and admin with the backup.manage permission');

        // Run backup + restore test through the page, then check cards.
        $this->actingAs($admin)->post(route('admin.backups.trigger'))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.backups.restore-test'))->assertSessionHas('success');

        $this->actingAs($admin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee('Backup is recent')
            ->assertSee('Encrypted (AES-256)')
            ->assertSee('Passed')
            ->assertSee('Download')
            ->assertSee('You can download')
            ->assertDontSee('Missed backup warning');

        // Officers and customers are blocked from the backups page entirely.
        $this->actingAs($officer)->get(route('admin.backups.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.backups.index'))->assertForbidden();
    }

    public function test_legacy_plain_backup_still_downloads_and_encrypted_download_works(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $this->shipmentFor($customer);

        // Legacy create() still works and records an honest unencrypted run.
        $legacy = app(BackupService::class)->create();
        $this->assertStringEndsWith('.sql.gz', $legacy['name']);
        $this->assertFileExists($legacy['path']);
        $legacyRun = BackupRun::where('filename', $legacy['name'])->firstOrFail();
        $this->assertFalse($legacyRun->encrypted);
        $this->assertSame('legacy', $legacyRun->source);

        // Legacy file is genuinely gzipped SQL (existing download path).
        $this->actingAs($admin)->get(route('admin.backups.download', $legacy['name']))
            ->assertOk()
            ->assertDownload($legacy['name']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.downloaded']);

        // Encrypted archive download also works via the same existing route.
        $enc = app(BackupService::class)->createEncryptedArchive();
        $res = $this->actingAs($admin)->get(route('admin.backups.download', $enc['name']));
        $res->assertOk()->assertDownload($enc['name']);
        $this->assertStringStartsWith(BackupService::ARCHIVE_MAGIC, (string) file_get_contents($enc['path']));

        // Unknown names / path traversal attempts 404.
        $this->actingAs($admin)->get(route('admin.backups.download', 'nope.zip.enc'))->assertNotFound();
        $this->actingAs($admin)->get('/portal/admin/backups/..%2F..%2F.env/download')->assertNotFound();

        // The backup list shows both types with their type badges.
        $this->actingAs($admin)->get(route('admin.backups.index'))
            ->assertOk()
            ->assertSee($legacy['name'])
            ->assertSee($enc['name'])
            ->assertSee('Legacy plain backup')
            ->assertSee('Encrypted (AES-256)');
    }

    public function test_telegram_only_receives_the_encrypted_archive_and_never_the_passphrase(): void
    {
        Setting::setValue('telegram_enabled', '1', 'bool', 'telegram');
        Setting::setValue('telegram_bot_token', '123456:TESTTOKEN', 'secret', 'telegram');
        Setting::setValue('telegram_chat_id', '999000111', 'string', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::flushCache();

        $admin = $this->admin();
        $this->customer();
        $this->shipmentFor(User::where('role', 'user')->firstOrFail());

        $this->actingAs($admin)->post(route('admin.backups.trigger'), ['send_telegram' => '1'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $run = BackupRun::firstOrFail();
        $passphrase = (string) Setting::getValue('backup_passphrase');
        $encryptedBytes = app(BackupService::class)->readContents($run->filename);

        $sent = Http::recorded();
        $this->assertNotEmpty($sent, 'Expected the encrypted archive to be sent to Telegram.');
        $sawDocument = false;
        foreach ($sent as [$request, $response]) {
            $body = (string) $request->body();
            // Never leak the passphrase or plaintext SQL to Telegram.
            $this->assertStringNotContainsString($passphrase, $body);
            $this->assertStringNotContainsString('INSERT INTO', $body);
            if (str_contains($request->url(), 'sendDocument')) {
                $sawDocument = true;
                $this->assertStringContainsString($run->filename, $body);
                // The uploaded payload is the encrypted archive, not a .sql.gz or plaintext.
                $this->assertStringNotContainsString('.sql.gz', $body);
                $this->assertStringStartsWith(BackupService::ARCHIVE_MAGIC, (string) $encryptedBytes);
            }
        }
        $this->assertTrue($sawDocument, 'Expected a Telegram sendDocument request for the archive.');
        $this->assertStringNotContainsString($passphrase, (string) session('success'));
    }
}

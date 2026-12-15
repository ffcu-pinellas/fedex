<?php

namespace App\Services;

use App\Models\BackupRun;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Backup confidence (G8).
 *
 * - createEncryptedArchive(): SQL dump -> zip -> AES-256-CBC + HMAC-SHA256,
 *   stored under storage/app/backups/ as fedex-backup-<stamp>.zip.enc.
 *   The passphrase lives in Setting `backup_passphrase` and is shown only on
 *   the admin Backups page; the encrypted archive is the only thing Telegram
 *   ever receives.
 * - restoreTest(): decrypts the newest encrypted archive in a temp dir, checks
 *   the HMAC, zip integrity, dump SHA-256 and row counts. It never touches the
 *   live database.
 * - status(): last backup/age, contents, restore-test result, download rights.
 *
 * The legacy plain gzipped SQL snapshot (create()) is kept so existing
 * downloads and any old scheduled callers keep working; every run is recorded
 * in `backup_runs` either way.
 */
class BackupService
{
    public const ARCHIVE_MAGIC = 'FDXBAK1';
    public const ARCHIVE_EXT = '.zip.enc';
    public const LEGACY_EXT = '.sql.gz';
    public const BACKUP_AGE_WARN_HOURS = 26;

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /** Disk-relative path on the database-backed `local` disk (survives redeploys). */
    public function diskPathFor(string $name): string
    {
        return 'backups/' . basename($name);
    }

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk('local');
    }

    /** Read a backup's bytes from the DB disk, falling back to the legacy filesystem copy. */
    public function readContents(string $name): ?string
    {
        $diskPath = $this->diskPathFor($name);
        try {
            if ($this->disk()->exists($diskPath)) {
                return (string) $this->disk()->get($diskPath);
            }
        } catch (\Throwable) {
            // fall through to legacy file
        }
        $path = $this->directory() . DIRECTORY_SEPARATOR . basename($name);

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    // ------------------------------------------------------------------
    // Archive creation
    // ------------------------------------------------------------------

    /**
     * Create an encrypted backup archive and record the run.
     *
     * @return array{path:string,name:string,size:int,encrypted:bool,tables:int,customers:int,shipments:int,run_id:int}
     */
    public function createEncryptedArchive(string $source = 'manual'): array
    {
        $dir = $this->directory();
        $stamp = now()->format('Ymd-His');
        $name = 'fedex-backup-' . $stamp . self::ARCHIVE_EXT;
        $n = 1;
        while (is_file($dir . DIRECTORY_SEPARATOR . $name) || $this->disk()->exists($this->diskPathFor($name))) {
            $n++;
            $name = 'fedex-backup-' . $stamp . '-' . $n . self::ARCHIVE_EXT;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $name;

        [$sql, $tables, $counts] = $this->buildDump();

        $manifest = [
            'app' => 'fedex-portal',
            'format' => 'fd-encrypted-zip-v1',
            'created_at' => now()->toIso8601String(),
            'tables' => $tables,
            'counts' => $counts,
            'plaintext_sha256' => hash('sha256', $sql),
        ];

        $zipPath = tempnam(sys_get_temp_dir(), 'fdxzip');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            throw new \RuntimeException('Could not create temporary archive.');
        }
        $zip->addFromString('database.sql', $sql);
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->close();

        $zipBytes = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        $blob = $this->encryptBlob($zipBytes, $this->passphrase());
        $diskPath = $this->diskPathFor($name);
        $this->disk()->put($diskPath, $blob);
        // Best-effort legacy filesystem copy (keeps `path` a real file for
        // existing callers/tests); the DB disk copy above is authoritative
        // and is the one that survives redeploys.
        @file_put_contents($path, $blob);
        @chmod($path, 0600);

        $run = $this->recordRun($name, strlen($blob), true, $counts, count($tables), $source);
        $this->prune((int) (Setting::getValue('backup_keep', '4') ?: 4));

        return [
            'path' => $path,
            'disk_path' => $diskPath,
            'name' => $name,
            'size' => strlen($blob),
            'encrypted' => true,
            'tables' => count($tables),
            'customers' => (int) $counts['customers'],
            'shipments' => (int) $counts['shipments'],
            'run_id' => (int) $run->id,
        ];
    }

    /**
     * Legacy plain gzipped SQL snapshot (kept for compatibility). Also records
     * a backup_runs row with encrypted=false so status cards stay honest.
     *
     * @return array{path:string,name:string,size:int,tables:int}
     */
    public function create(): array
    {
        $dir = $this->directory();
        $name = 'fedex-backup-' . now()->format('Ymd-His') . self::LEGACY_EXT;
        $path = $dir . DIRECTORY_SEPARATOR . $name;

        [$sql, $tables, $counts] = $this->buildDump();
        $gz = gzencode($sql, 9);
        $this->disk()->put($this->diskPathFor($name), $gz);
        File::put($path, $gz);

        $this->recordRun($name, strlen($gz), false, $counts, count($tables), 'legacy');
        $this->prune((int) (Setting::getValue('backup_keep', '4') ?: 4));

        return ['path' => $path, 'disk_path' => $this->diskPathFor($name), 'name' => $name, 'size' => strlen($gz), 'tables' => count($tables)];
    }

    /**
     * Build the SQL dump for all tables.
     *
     * @return array{0:string,1:string[],2:array{customers:int,shipments:int,users:int}}
     */
    private function buildDump(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $tables = $this->tableNames($driver);

        $counts = [
            'customers' => User::where('role', 'user')->count(),
            'shipments' => Shipment::withTrashed()->count(),
            'users' => User::count(),
        ];

        $sql = '-- FedEx portal backup ' . now()->toDateTimeString() . "\n";
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $sql .= "SET FOREIGN_KEY_CHECKS=0;\n";
        }
        $sql .= "\n";

        foreach ($tables as $table) {
            $sql .= '-- Table: ' . $table . "\n";
            try {
                $cols = Schema::getColumnListing($table);
                if ($cols === []) {
                    continue;
                }
                $colList = '`' . implode('`,`', $cols) . '`';
                $query = DB::table($table)->orderBy($cols[0]);
                // Never dump prior backup archives: they live in stored_files
                // under backups/ and would make every backup contain all
                // previous ones (exponential growth). A restore brings back
                // business files from stored_files, not the backups themselves.
                if ($table === 'stored_files' && in_array('path', $cols, true)) {
                    $query->where('path', 'not like', 'backups/%');
                }
                $rows = $query->cursor();
                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($cols as $c) {
                        $vals[] = $this->sqlValue($row->{$c} ?? null, $driver, $table, $c);
                    }
                    $sql .= 'INSERT INTO `' . $table . '` (' . $colList . ') VALUES (' . implode(',', $vals) . ");\n";
                }
            } catch (\Throwable $e) {
                $sql .= '-- SKIPPED ' . $table . ': ' . str_replace(["\r", "\n"], ' ', $e->getMessage()) . "\n";
            }
            $sql .= "\n";
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        }

        return [$sql, $tables, $counts];
    }

    /** @return string[] */
    private function tableNames(string $driver): array
    {
        try {
            return match ($driver) {
                'sqlite' => array_map(
                    fn ($r) => (string) ($r->name ?? ''),
                    DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
                ),
                'pgsql' => array_map(
                    fn ($r) => (string) ($r->tablename ?? ''),
                    DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")
                ),
                default => collect(DB::select('SHOW TABLES'))->map(fn ($row) => (string) array_values((array) $row)[0])->all(),
            };
        } catch (\Throwable) {
            return [];
        }
    }

    private function sqlValue($value, string $driver, ?string $table = null, ?string $column = null): string
    {
        if ($value === null) {
            return 'NULL';
        }
        // Raw file bytes (stored_files.contents) must round-trip exactly:
        // a hex literal preserves \0 and every other byte, unlike the
        // escaped-string path below which strips NULs and corrupts blobs.
        if ($table === 'stored_files' && $column === 'contents') {
            return "X'" . bin2hex((string) $value) . "'";
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $string = (string) $value;
        if ($driver === 'sqlite') {
            return "'" . str_replace("'", "''", $string) . "'";
        }

        return "'" . str_replace(
            ['\\', "'", "\n", "\r", "\0"],
            ['\\\\', "\\'", '\\n', '\\r', ''],
            $string
        ) . "'";
    }

    private function recordRun(string $name, int $size, bool $encrypted, array $counts, int $tables, string $source): BackupRun
    {
        return BackupRun::create([
            'filename' => $name,
            'size' => $size,
            'encrypted' => $encrypted,
            'customers_count' => (int) ($counts['customers'] ?? 0),
            'shipments_count' => (int) ($counts['shipments'] ?? 0),
            'tables_count' => $tables,
            'source' => $source,
            'created_by' => auth()->id(),
        ]);
    }

    // ------------------------------------------------------------------
    // Encryption helpers
    // ------------------------------------------------------------------

    /** The one-and-only passphrase; generated once and stored in Setting `backup_passphrase`. */
    public function passphrase(bool $rotate = false): string
    {
        $current = (string) Setting::getValue('backup_passphrase', '');
        if (! $rotate && $current !== '') {
            return $current;
        }
        $new = 'fdx-' . bin2hex(random_bytes(24));
        Setting::setValue('backup_passphrase', $new, 'secret', 'backup');
        Setting::flushCache();

        return $new;
    }

    private function encryptBlob(string $plain, string $passphrase): string
    {
        $key = hash('sha256', $passphrase, true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('Backup encryption failed.');
        }
        $hmac = hash_hmac('sha256', $iv . $cipher, $key, true);

        return self::ARCHIVE_MAGIC . $iv . $hmac . $cipher;
    }

    /** @return string|null decrypted plaintext or null when the archive is invalid/tampered */
    private function decryptBlob(string $blob, string $passphrase): ?string
    {
        $header = strlen(self::ARCHIVE_MAGIC);
        if (strlen($blob) < $header + 16 + 32 + 16 || substr($blob, 0, $header) !== self::ARCHIVE_MAGIC) {
            return null;
        }
        $iv = substr($blob, $header, 16);
        $hmac = substr($blob, $header + 16, 32);
        $cipher = substr($blob, $header + 16 + 32);

        $key = hash('sha256', $passphrase, true);
        $expected = hash_hmac('sha256', $iv . $cipher, $key, true);
        if (! hash_equals($expected, $hmac)) {
            return null;
        }
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return $plain === false ? null : $plain;
    }

    // ------------------------------------------------------------------
    // Restore test
    // ------------------------------------------------------------------

    /**
     * Decrypt + verify the newest encrypted archive without touching the live DB.
     *
     * @return array<string,mixed>
     */
    public function restoreTest(): array
    {
        $checkedAt = now();
        $result = [
            'ok' => false,
            'archive' => null,
            'checked_at' => $checkedAt->toIso8601String(),
            'integrity' => ['magic' => false, 'hmac' => false, 'decrypt' => false, 'zip' => false, 'sha256' => false],
            'manifest' => [],
            'dump_counts' => [],
            'live_counts' => $this->liveCounts(),
            'live_matches' => false,
            'message' => '',
        ];

        try {
            $archive = $this->latestEncryptedArchivePath();
            if (! $archive) {
                $result['message'] = 'No encrypted backup archive was found. Run a backup first.';
                $this->recordRestoreResult(false, $result['message']);

                return $result;
            }
            $result['archive'] = basename($archive);

            $blob = $this->readContents(basename($archive)) ?? '';
            if ($blob === '' ) {
                // latestEncryptedArchivePath may have returned a legacy filesystem path.
                $blob = is_file($archive) ? (string) file_get_contents($archive) : '';
            }
            $result['integrity']['magic'] = str_starts_with($blob, self::ARCHIVE_MAGIC);

            $plain = $this->decryptBlob($blob, $this->passphrase());
            $result['integrity']['hmac'] = $plain !== null;
            $result['integrity']['decrypt'] = $plain !== null;

            if ($plain === null) {
                $result['message'] = 'Integrity check failed: the archive could not be decrypted or its HMAC does not match.';

                return $this->finishRestoreTest($result);
            }

            $tmp = tempnam(sys_get_temp_dir(), 'fdxrestore');
            file_put_contents($tmp, $plain);
            $zip = new \ZipArchive();
            $opened = $zip->open($tmp);
            if ($opened !== true) {
                @unlink($tmp);
                $result['message'] = 'Integrity check failed: the decrypted payload is not a readable zip archive.';

                return $this->finishRestoreTest($result);
            }
            $result['integrity']['zip'] = true;

            $manifestJson = $zip->getFromName('manifest.json');
            $sql = $zip->getFromName('database.sql');
            $zip->close();
            @unlink($tmp);

            if (! is_string($manifestJson) || ! is_string($sql)) {
                $result['message'] = 'Integrity check failed: manifest.json or database.sql is missing from the archive.';

                return $this->finishRestoreTest($result);
            }

            $manifest = json_decode($manifestJson, true);
            if (! is_array($manifest)) {
                $result['message'] = 'Integrity check failed: manifest.json is unreadable.';

                return $this->finishRestoreTest($result);
            }
            $result['manifest'] = [
                'created_at' => $manifest['created_at'] ?? null,
                'tables' => $manifest['tables'] ?? [],
                'counts' => $manifest['counts'] ?? [],
                'plaintext_sha256' => $manifest['plaintext_sha256'] ?? null,
            ];

            $result['integrity']['sha256'] = is_string($manifest['plaintext_sha256'] ?? null)
                && hash_equals($manifest['plaintext_sha256'], hash('sha256', $sql));

            if (! $result['integrity']['sha256']) {
                $result['message'] = 'Integrity check failed: the SQL dump does not match the checksum in the manifest.';

                return $this->finishRestoreTest($result);
            }

            // Row counts read out of the decrypted dump.
            $dumpCounts = [
                'users' => preg_match_all('/^INSERT INTO `users` /m', $sql),
                'shipments' => preg_match_all('/^INSERT INTO `shipments` /m', $sql),
                'customers' => 0,
            ];
            $rows = preg_match_all('/^INSERT INTO `[^`]+` /m', $sql);
            $dumpCounts['rows'] = $rows;
            $manifestCounts = is_array($manifest['counts'] ?? null) ? $manifest['counts'] : [];
            $result['dump_counts'] = $dumpCounts;
            $result['live_counts'] = $this->liveCounts();

            $countsMatch = (int) ($manifestCounts['users'] ?? -1) === (int) $dumpCounts['users']
                && (int) ($manifestCounts['shipments'] ?? -1) === (int) $dumpCounts['shipments'];

            $liveMatches = (int) $dumpCounts['users'] === (int) $result['live_counts']['users']
                && (int) $dumpCounts['shipments'] === (int) $result['live_counts']['shipments'];
            $result['live_matches'] = $liveMatches;

            if (! $countsMatch) {
                $result['message'] = 'Row-count check failed: the dump does not contain the rows recorded in the manifest.';

                return $this->finishRestoreTest($result);
            }

            $result['ok'] = true;
            $result['message'] = 'Archive decrypted, HMAC + SHA-256 verified, zip readable, and row counts match the manifest (users: '
                . $dumpCounts['users'] . ', shipments: ' . $dumpCounts['shipments'] . ').'
                . ($liveMatches ? ' Row counts match the live database.' : ' Live database has changed since this backup (expected).');

            return $this->finishRestoreTest($result);
        } catch (\Throwable $e) {
            $result['ok'] = false;
            $result['message'] = 'Restore test failed: ' . $e->getMessage();

            return $this->finishRestoreTest($result);
        }
    }

    /** @param array<string,mixed> $result */
    private function finishRestoreTest(array $result): array
    {
        $this->recordRestoreResult((bool) $result['ok'], (string) ($result['message'] ?? ''), $result);

        return $result;
    }

    /** @param array<string,mixed> $result */
    private function recordRestoreResult(bool $ok, string $message, array $result = []): void
    {
        try {
            Setting::setValue('backup_last_restore_test_at', now()->toDateTimeString(), 'string', 'backup');
            Setting::setValue('backup_last_restore_status', $ok ? 'passed' : 'failed: ' . \Illuminate\Support\Str::limit($message, 300), 'string', 'backup');
            if ($result !== []) {
                Setting::setValue('backup_last_restore_details', json_encode([
                    'archive' => $result['archive'] ?? null,
                    'integrity' => $result['integrity'] ?? [],
                    'dump_counts' => $result['dump_counts'] ?? [],
                    'live_counts' => $result['live_counts'] ?? [],
                    'live_matches' => $result['live_matches'] ?? false,
                ], JSON_UNESCAPED_SLASHES), 'text', 'backup');
            }
            Setting::flushCache();
        } catch (\Throwable) {
            // never let the status write break the test
        }
    }

    public function latestEncryptedArchivePath(): ?string
    {
        $run = BackupRun::where('encrypted', true)->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($run) {
            $diskPath = $this->diskPathFor((string) $run->filename);
            if ($this->disk()->exists($diskPath)) {
                return $diskPath;
            }
            $candidate = $this->directory() . DIRECTORY_SEPARATOR . basename((string) $run->filename);
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        // Newest DB-disk archive.
        try {
            $diskFiles = collect($this->disk()->files('backups'))
                ->filter(fn ($f) => str_ends_with($f, self::ARCHIVE_EXT))
                ->sortByDesc(fn ($f) => $this->disk()->lastModified($f) ?: 0);
            if ($diskFiles->isNotEmpty()) {
                return $diskFiles->first();
            }
        } catch (\Throwable) {
        }
        $dir = $this->directory();
        $files = glob($dir . DIRECTORY_SEPARATOR . 'fedex-backup-*' . self::ARCHIVE_EXT) ?: [];
        usort($files, fn ($a, $b) => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0));

        return $files[0] ?? null;
    }

    /** @return array{users:int,customers:int,shipments:int,tables:int} */
    public function liveCounts(): array
    {
        return [
            'users' => User::count(),
            'customers' => User::where('role', 'user')->count(),
            'shipments' => Shipment::withTrashed()->count(),
            'tables' => count($this->tableNames(DB::connection()->getDriverName())),
        ];
    }

    // ------------------------------------------------------------------
    // Status
    // ------------------------------------------------------------------

    /**
     * Everything the admin Backups page needs.
     *
     * @return array<string,mixed>
     */
    public function status(): array
    {
        $runs = BackupRun::query()->orderByDesc('created_at')->orderByDesc('id')->get();
        $last = $runs->first();
        $lastEncrypted = $runs->firstWhere('encrypted', true);

        $ageHours = null;
        if ($last?->created_at) {
            $ageHours = round(max(0, $last->created_at->diffInMinutes(now(), true)) / 60, 2);
        }
        $threshold = self::BACKUP_AGE_WARN_HOURS;
        $missed = $ageHours === null || $ageHours > $threshold;

        $restoreAtRaw = Setting::getValue('backup_last_restore_test_at');
        $restoreAt = null;
        if ($restoreAtRaw) {
            try {
                $restoreAt = Carbon::parse((string) $restoreAtRaw);
            } catch (\Throwable) {
                $restoreAt = null;
            }
        }

        $user = auth()->user();
        $canDownload = false;
        if ($user) {
            try {
                $canDownload = $user->isSuperAdmin()
                    || ($user->isAdmin() && app(PermissionService::class)->can($user, 'backup.manage'));
            } catch (\Throwable) {
                $canDownload = $user->isAdmin();
            }
        }

        return [
            'last_backup' => $last ? [
                'id' => $last->id,
                'name' => $last->filename,
                'created_at' => $last->created_at,
                'age_hours' => $ageHours,
                'size' => (int) $last->size,
                'encrypted' => (bool) $last->encrypted,
                'source' => $last->source,
                'customers' => (int) $last->customers_count,
                'shipments' => (int) $last->shipments_count,
                'tables' => (int) $last->tables_count,
                'file_exists' => $this->disk()->exists($this->diskPathFor((string) $last->filename)) || is_file($this->directory() . DIRECTORY_SEPARATOR . basename((string) $last->filename)),
            ] : null,
            'last_encrypted_backup' => $lastEncrypted ? [
                'name' => $lastEncrypted->filename,
                'created_at' => $lastEncrypted->created_at,
                'size' => (int) $lastEncrypted->size,
            ] : null,
            'age_hours' => $ageHours,
            'missed' => $missed,
            'warn_after_hours' => $threshold,
            'contents' => $this->liveCounts(),
            'last_restore_test_at' => $restoreAt,
            'last_restore_status' => Setting::getValue('backup_last_restore_status'),
            'last_restore_details' => json_decode((string) Setting::getValue('backup_last_restore_details', '[]'), true) ?: [],
            'can_download' => $canDownload,
            'download_permission' => 'backup.manage',
            'download_roles' => ['super_admin', 'admin'],
            'passphrase' => $this->passphrase(),
            'passphrase_generated' => (string) Setting::getValue('backup_passphrase', '') !== '',
            'recent' => $runs->take(12),
            'archives' => $this->list(),
            'keep' => (int) (Setting::getValue('backup_keep', '4') ?: 4),
        ];
    }

    // ------------------------------------------------------------------
    // Files
    // ------------------------------------------------------------------

    /**
     * Every downloadable backup file (legacy .sql.gz and encrypted .zip.enc).
     *
     * @return array<int,array{name:string,size:int,modified:string,encrypted:bool,mtime:int}>
     */
    public function list(): array
    {
        $out = [];
        $seen = [];
        try {
            foreach ($this->disk()->files('backups') as $file) {
                $name = basename($file);
                if (! str_ends_with($name, self::LEGACY_EXT) && ! str_ends_with($name, self::ARCHIVE_EXT)) {
                    continue;
                }
                $seen[$name] = true;
                $mtime = $this->disk()->lastModified($file) ?: time();
                $out[] = [
                    'name' => $name,
                    'disk_path' => $file,
                    'size' => $this->disk()->size($file) ?: 0,
                    'modified' => date('Y-m-d H:i:s', $mtime),
                    'encrypted' => str_ends_with($name, self::ARCHIVE_EXT),
                    'mtime' => $mtime,
                ];
            }
        } catch (\Throwable) {
        }
        $dir = $this->directory();
        $files = array_merge(
            glob($dir . DIRECTORY_SEPARATOR . '*' . self::LEGACY_EXT) ?: [],
            glob($dir . DIRECTORY_SEPARATOR . '*' . self::ARCHIVE_EXT) ?: []
        );
        foreach ($files as $file) {
            $name = basename($file);
            if (isset($seen[$name])) {
                continue;
            }
            $mtime = filemtime($file) ?: time();
            $out[] = [
                'name' => $name,
                'disk_path' => null,
                'size' => filesize($file) ?: 0,
                'modified' => date('Y-m-d H:i:s', $mtime),
                'encrypted' => str_ends_with($name, self::ARCHIVE_EXT),
                'mtime' => $mtime,
            ];
        }
        usort($out, fn ($a, $b) => $b['mtime'] <=> $a['mtime'] ?: strcmp($b['name'], $a['name']));

        return $out;
    }

    /** Disk-relative path when the archive is in the DB disk, else the legacy filesystem path, else null. */
    public function pathFor(string $name): ?string
    {
        $safe = basename($name);
        $allowed = str_ends_with($safe, self::LEGACY_EXT) || str_ends_with($safe, self::ARCHIVE_EXT);
        if (! $allowed) {
            return null;
        }
        $diskPath = $this->diskPathFor($safe);
        if ($this->disk()->exists($diskPath)) {
            return $diskPath;
        }
        $path = $this->directory() . DIRECTORY_SEPARATOR . $safe;

        return is_file($path) ? $path : null;
    }

    public function prune(int $keep): void
    {
        $keep = max(1, $keep);
        $files = $this->list();
        foreach (array_slice($files, $keep) as $old) {
            $path = $this->directory() . DIRECTORY_SEPARATOR . $old['name'];
            if (is_file($path)) {
                @unlink($path);
            }
            try {
                $this->disk()->delete($this->diskPathFor($old['name']));
            } catch (\Throwable) {
            }
            try {
                BackupRun::where('filename', $old['name'])->delete();
            } catch (\Throwable) {
                // pruning must never fail a backup
            }
        }
    }
}

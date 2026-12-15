<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * stored_files housekeeping: usage report by path prefix, orphan detection
 * and grace-period purge. A file is "referenced" when any owning record
 * still points at its path; thumbnails (`*_thumb.webp`) follow their
 * original automatically, and backups/ archives are never purged here
 * (BackupService owns their retention).
 */
class StorageHousekeepingService
{
    /** @return string[] every stored-file path referenced by a live record */
    public function referencedPaths(): array
    {
        $refs = [];
        $collect = function (string $table, string $column) use (&$refs) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                return;
            }
            DB::table($table)->whereNotNull($column)->where($column, '!=', '')->pluck($column)
                ->each(function ($p) use (&$refs) {
                    $refs[] = trim(str_replace('\\', '/', (string) $p), '/');
                });
        };
        $collect('shipments', 'pod_photo_path');
        $collect('shipments', 'pod_signature_path');
        $collect('shipments', 'package_photo_path');
        $collect('tracking_events', 'photo_path');
        $collect('documents', 'path');
        $collect('shipment_photos', 'path');
        $collect('staff_messages', 'file_path');
        $collect('ticket_messages', 'attachment_path');
        $collect('ticket_attachments', 'path');
        $collect('claim_attachments', 'path');

        return array_values(array_unique($refs));
    }

    public static function isThumbnail(string $path): bool
    {
        return str_ends_with(strtolower($path), '_thumb.webp');
    }

    public static function originalFor(string $thumbPath): ?string
    {
        if (! self::isThumbnail($thumbPath)) {
            return null;
        }

        return preg_replace('/_thumb\.webp$/i', '', $thumbPath);
    }

    /** @return array{total_files:int,total_bytes:int,by_prefix:array,oldest:array,orphans:int,orphan_bytes:int} */
    public function report(): array
    {
        $totalFiles = StoredFile::count();
        $totalBytes = (int) (DB::table('stored_files')->selectRaw('COALESCE(SUM(LENGTH(contents)),0) AS b')->value('b') ?? 0);

        $byPrefix = [];
        $rows = DB::select("SELECT path, LENGTH(contents) AS bytes FROM stored_files");
        $sizes = [];
        foreach ($rows as $r) {
            $path = (string) $r->path;
            $prefix = explode('/', $path)[0] ?: '(root)';
            $byPrefix[$prefix] ??= ['files' => 0, 'bytes' => 0];
            $byPrefix[$prefix]['files']++;
            $byPrefix[$prefix]['bytes'] += (int) $r->bytes;
            $sizes[$path] = (int) $r->bytes;
        }
        uasort($byPrefix, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);

        $oldest = StoredFile::orderBy('created_at')->limit(20)
            ->get(['id', 'path', 'mime_type', 'created_at'])
            ->map(fn ($f) => ['path' => $f->path, 'mime_type' => $f->mime_type, 'created_at' => $f->created_at?->toDateTimeString(), 'bytes' => $sizes[$f->path] ?? null])
            ->all();

        $referenced = array_flip($this->referencedPaths());
        $orphans = 0;
        $orphanBytes = 0;
        foreach ($rows as $r) {
            $path = trim(str_replace('\\', '/', (string) $r->path), '/');
            if (str_starts_with($path, 'backups/')) {
                continue;
            }
            $original = self::originalFor($path);
            $key = $original ?? $path;
            if (! isset($referenced[$key])) {
                $orphans++;
                $orphanBytes += (int) $r->bytes;
            }
        }

        return [
            'total_files' => $totalFiles,
            'total_bytes' => $totalBytes,
            'by_prefix' => $byPrefix,
            'oldest' => $oldest,
            'orphans' => $orphans,
            'orphan_bytes' => $orphanBytes,
        ];
    }

    /** Delete unreferenced files older than the grace window. Returns count deleted. */
    public function purgeOrphans(?int $graceDays = null): int
    {
        $graceDays ??= max(0, (int) (Setting::getValue('stored_files_orphan_grace_days', '7') ?: 7));
        $cutoff = now()->subDays($graceDays);
        $referenced = array_flip($this->referencedPaths());

        $deleted = 0;
        StoredFile::where('created_at', '<=', $cutoff)->orderBy('id')->each(function ($file) use ($referenced, &$deleted) {
            $path = trim(str_replace('\\', '/', (string) $file->path), '/');
            if (str_starts_with($path, 'backups/')) {
                return;
            }
            $original = self::originalFor($path);
            $key = $original ?? $path;
            // Keep the original's thumbnail in sync, and never orphan a
            // thumbnail whose original is still referenced.
            if (isset($referenced[$key])) {
                return;
            }
            $file->delete();
            $deleted++;
            // Deleting an original also removes its thumbnail.
            if ($original === null) {
                StoredFile::where('path', ImageThumbnailService::thumbPathFor($path))->delete();
            }
        });

        return $deleted;
    }
}

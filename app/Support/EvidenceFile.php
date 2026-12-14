<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves privately stored evidence/attachments inline (browser preview) or as
 * a download, after the calling controller has checked ownership.
 */
class EvidenceFile
{
    public static function respond(string $path, string $originalName = '', ?string $mime = null, bool $download = false): Response
    {
        $disk = Storage::disk('local');
        abort_unless($path !== '' && $disk->exists($path), 404);

        $name = $originalName !== '' ? $originalName : basename($path);
        $name = str_replace(['"', "\r", "\n"], '', $name);

        if ($download) {
            return $disk->download($path, $name);
        }

        $type = $mime ?: ($disk->mimeType($path) ?: 'application/octet-stream');

        // The local disk is database-backed, so serve the stored bytes
        // directly instead of a filesystem path.
        return response($disk->get($path), 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ~800px WebP thumbnails for POD / tracking-event / package photos.
 *
 * Convention: the thumbnail for `pods/1/abc.jpg` is `pods/1/abc_thumb.webp`
 * on the same (database-backed) local disk. Generation is best-effort: any
 * failure (no GD, undecodable image, non-image bytes) simply leaves no
 * thumbnail and callers fall back to the original file.
 */
class ImageThumbnailService
{
    public const MAX_WIDTH = 800;
    public const QUALITY = 82;

    public static function thumbPathFor(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $dir = dirname($path);
        $base = pathinfo($path, PATHINFO_FILENAME);

        return ($dir === '.' || $dir === '' ? '' : $dir . '/') . $base . '_thumb.webp';
    }

    public function supported(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagewebp') && defined('IMG_WEBP');
    }

    /**
     * Create (or overwrite) the WebP thumbnail for a stored image file.
     * Returns the thumbnail disk path, or null when it could not be made.
     */
    public function makeForPath(string $path): ?string
    {
        if (! $this->supported() || str_ends_with(strtolower($path), '_thumb.webp')) {
            return null;
        }
        try {
            $disk = Storage::disk('local');
            if (! $disk->exists($path)) {
                return null;
            }
            $bytes = (string) $disk->get($path);
            $thumb = $this->makeFromBytes($bytes);
            if ($thumb === null) {
                return null;
            }
            $thumbPath = self::thumbPathFor($path);
            $disk->put($thumbPath, $thumb);

            return $thumbPath;
        } catch (\Throwable $e) {
            Log::warning('thumbnail generation failed', ['path' => $path, 'error' => \Illuminate\Support\Str::limit($e->getMessage(), 200)]);

            return null;
        }
    }

    /** Build a resized WebP from raw image bytes. Null when not a decodable raster image. */
    public function makeFromBytes(string $bytes): ?string
    {
        if (! $this->supported() || $bytes === '') {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($src);

            return null;
        }
        // Preserve transparency (signatures/PNGs) where possible.
        imagealphablending($src, true);
        if ($w > self::MAX_WIDTH) {
            $newW = self::MAX_WIDTH;
            $newH = max(1, (int) round($h * self::MAX_WIDTH / $w));
            $dst = imagecreatetruecolor($newW, $newH);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        } else {
            $dst = $src;
            $src = null;
        }
        ob_start();
        $ok = @imagewebp($dst, null, self::QUALITY);
        $out = ob_get_clean();
        if ($dst !== $src && $dst !== null) {
            imagedestroy($dst);
        }
        if ($src !== null) {
            imagedestroy($src);
        }

        return $ok && is_string($out) && $out !== '' ? $out : null;
    }

    /** Backfill thumbnails for every stored image that lacks one. Returns [made, skipped]. */
    public function backfill(?int $limit = null): array
    {
        $made = 0;
        $skipped = 0;
        try {
            $files = Storage::disk('local')->allFiles();
        } catch (\Throwable) {
            return [0, 0];
        }
        foreach ($files as $file) {
            if ($limit !== null && ($made + $skipped) >= $limit) {
                break;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true) || str_ends_with(strtolower($file), '_thumb.webp')) {
                continue;
            }
            $thumbPath = self::thumbPathFor($file);
            if (Storage::disk('local')->exists($thumbPath)) {
                $skipped++;

                continue;
            }
            if ($this->makeForPath($file) !== null) {
                $made++;
            } else {
                $skipped++;
            }
        }

        return [$made, $skipped];
    }
}

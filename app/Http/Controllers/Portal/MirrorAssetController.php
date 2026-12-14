<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the crawled FedEx mirror (CSS/JS/fonts/images/static HTML) from
 * `fedex-mirror/` through Laravel.
 *
 * Why: production relies on Apache alias/rewrite rules plus symlinks created
 * by the Dockerfile. That made every FedEx design-system asset 404 under
 * `php artisan serve`, other web servers, and health checks, leaving the
 * header/footer and the public pages unstyled. This controller makes the
 * mirror portable: any request that maps to a real file inside fedex-mirror
 * is streamed with the correct content type and long-lived cache headers.
 */
class MirrorAssetController extends Controller
{
    /** Host folders inside fedex-mirror/. */
    private const HOSTS = [
        'www.fedex.com',
        'www.office.fedex.com',
        'digital-blog.fedex.com',
        'fedex-static.brightspotgocdn.com',
        'fedex-dims.brightspotgocdn.com',
        'cdn.optimizely.com',
        'code.jquery.com',
        'cdn.appdynamics.com',
        'cdn.bfldr.com',
        'frame.bfldr.com',
        'js.datadome.co',
        'maps.googleapis.com',
        'www.kaltura.com',
        'survey.us.confirmit.com',
        'page.message.fedex.com',
        'image.message.fedex.com',
        'unpkg.com',
        'cdn.bfldr.com',
    ];

    public function serve(string $path): BinaryFileResponse
    {
        $path = str_replace('\\', '/', $path);
        abort_if(str_contains($path, '..') || str_starts_with($path, '/'), 404);

        $root = realpath(base_path('fedex-mirror'));
        abort_unless($root, 404);

        // Candidate 1: direct path inside the mirror (shared assets).
        // Candidate 2..n: inside each mirrored host folder.
        $candidates = array_merge(
            [$root . '/' . $path],
            array_map(fn (string $host) => $root . '/' . $host . '/' . $path, self::HOSTS),
        );

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if (! $real || ! is_file($real)) {
                continue;
            }
            // Never escape the mirror root, even through a crafted symlink.
            if (! str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                continue;
            }

            return $this->fileResponse($real);
        }

        abort(404);
    }

    private function fileResponse(string $absolutePath): BinaryFileResponse
    {
        $mime = match (strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=UTF-8',
            'js', 'mjs' => 'text/javascript; charset=UTF-8',
            'json' => 'application/json',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'ico' => 'image/x-icon',
            'pdf' => 'application/pdf',
            'html', 'htm' => 'text/html; charset=UTF-8',
            default => 'application/octet-stream',
        };

        return response()->file($absolutePath, [
            'Content-Type' => $mime,
            // Mirror assets are scraped once and immutable from the app's POV.
            'Cache-Control' => 'public, max-age=604800, immutable',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}

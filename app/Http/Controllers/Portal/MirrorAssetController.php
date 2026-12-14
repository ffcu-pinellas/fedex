<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\MirrorLocalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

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
 *
 * It is also the last line of defence for "fully local" mirror pages:
 *   - HTML/CSS/JS are passed through MirrorLocalizer, which rewrites absolute
 *     FedEx/CDN URLs to local equivalents and neutralises third-party
 *     analytics, beacons and unmapped scripts,
 *   - directory requests resolve to their index.html (and `<path>.html`),
 *   - legacy FedEx application URLs are intentionally redirected to our own
 *     equivalent pages instead of exposing a dead scraped SPA shell,
 *   - unknown paths abort(404) so we never soft-404 into the homepage.
 */
class MirrorAssetController extends Controller
{
    private ?MirrorLocalizer $localizer = null;

    private function localizer(): MirrorLocalizer
    {
        // Constructed lazily: the mirror root is a path, not a container binding.
        return $this->localizer ??= new MirrorLocalizer(base_path('fedex-mirror'));
    }

    public function serve(Request $request, string $path): Response
    {
        $path = str_replace('\\', '/', $path);
        abort_if(str_contains($path, '..') || str_starts_with($path, '/'), 404);

        $normalized = trim($path, '/');

        // 0. First-party assets (portal-assets/*, sw.js, manifest, robots, favicon,
        //    images/*). Apache normally streams public/ directly, but on some hosts
        //    those requests fall through to Laravel; serve them from public/ or the
        //    bundled copy in resources/site-assets/ instead of returning a mirror stub.
        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        if ($normalized !== '' && $ext !== 'php' && $ext !== 'html' && $ext !== 'htm') {
            foreach ([public_path($normalized), resource_path('site-assets/' . $normalized)] as $candidate) {
                if (is_file($candidate)) {
                    return $this->fileResponse($candidate);
                }
            }
        }
        // 1. Intentional redirects for legacy FedEx app URLs whose scraped
        //    shells cannot work locally (external APIs, dead sessions, ...).
        if ($redirect = $this->legacyRedirect($normalized)) {
            return $redirect;
        }

        // 2. Resolve a mirror file (directory index, .html suffix, query-string
        //    crawl aliases and `_mirror/<host>/...` prefixes included).
        $file = $this->localizer()->resolveRequestPath($path, $request->getQueryString());
        if (! $file) {
            // Referenced assets the crawler never captured (dynamic FedEx image
            // service, deleted DAM images, analytics stub scripts) get a local
            // placeholder/stub instead of a 404. Real pages still 404.
            if ($placeholder = $this->missingAssetResponse($path)) {
                return $placeholder;
            }
            abort(404);
        }

        // 2b. Crawled "Redirecting..." stubs: follow the mirror's own meta
        //     refresh to the target page (the live site moved these URLs).
        if ($stubRedirect = $this->redirectStub($file)) {
            return $stubRedirect;
        }

        // 3. Localise text assets; stream binaries untouched.
        if ($this->localizer()->isHtmlFile($file)) {
            return $this->localizedResponse((string) file_get_contents($file), 'text/html; charset=UTF-8');
        }
        if ($this->localizer()->isCssFile($file)) {
            return $this->localizedResponse(
                $this->localizer()->localizeCss((string) file_get_contents($file)),
                'text/css; charset=UTF-8'
            );
        }
        if ($this->localizer()->isJsFile($file)) {
            return $this->localizedResponse(
                $this->localizer()->localizeJs((string) file_get_contents($file)),
                'text/javascript; charset=UTF-8'
            );
        }

        return $this->fileResponse($file);
    }

    /**
     * Old FedEx application entry points that must land on our equivalent page.
     * The mirror copies are scraped SPA shells that would either 404 further or
     * call FedEx APIs, so a redirect is the honest local equivalent.
     */
    private function legacyRedirect(string $path): ?RedirectResponse
    {
        if ($path === '') {
            return null;
        }

        // Static assets that happen to live under a legacy prefix (e.g.
        // /shippingplus/styles-GTNUB4Q6.css, /shippingplus/fonts/*.woff2) must
        // always be streamed, never redirected to an app page.
        if (preg_match('/\.(css|js|mjs|json|map|woff2?|ttf|eot|otf|svg|png|jpe?g|gif|webp|ico)$/i', $path)) {
            return null;
        }

        $first = explode('/', $path)[0];
        $authenticated = auth()->check();

        // Our own header links to /portal/admin; no route is registered for it,
        // so send it to the admin entry (which redirects to login/dashboard).
        if ($path === 'portal/admin' || str_starts_with($path, 'portal/admin/')) {
            return redirect('/admin');
        }

        if ($first === 'apps' && str_starts_with($path, 'apps/shipadmin')) {
            return redirect('/portal/admin/dashboard');
        }
        if ($first === 'apps' && str_starts_with($path, 'apps/myprofile')) {
            return redirect($authenticated ? '/portal/account' : '/portal/login');
        }
        if ($first === 'ecap' || $first === 'eclaims') {
            return redirect('/portal/claims');
        }
        if ($first === 'payment' || str_starts_with($path, 'online/billing')) {
            return redirect($authenticated ? '/portal/admin/payments' : '/portal/support');
        }
        if (in_array($first, ['profile', 'profile-overview', 'preferences'], true)) {
            return redirect($authenticated ? '/portal/account' : '/portal/login');
        }
        if ($first === 'shippingplus') {
            return redirect($authenticated ? '/portal/ship' : '/portal/ship/guest');
        }
        if (str_starts_with($path, 'wtrk/fedextracking') || $first === 'fedextracking') {
            return redirect('/portal/track');
        }
        if ($first === 'accountupdate') {
            return redirect('/portal/account');
        }
        // Public FedEx marketing/account pages whose functionality lives in our app:
        // send direct mirror URLs to the app-owned page instead of a scraped shell.
        $appPages = [
            'en-us/tracking' => '/portal/track',
            'en-us/tracking/advanced' => '/portal/track',
            'en-us/customer-support' => '/portal/support',
            'en-us/customer-support/faqs' => '/portal/support',
            'en-us/customer-support/claims' => '/portal/claims',
            'en-us/manage-account' => '/portal/login',
            'en-us/billing-online' => $authenticated ? '/portal/account' : '/portal/login',
            'en-us/shipping' => $authenticated ? '/portal/ship' : '/portal/ship/guest',
            'en-us/shipping/ship-manager/login' => $authenticated ? '/portal/ship' : '/portal/ship/guest',
            'en-us/shipping/schedule-manage-pickups' => '/portal/support',
            'en-us/shipping/packing' => '/office/print-products',
            'en-us/shipping/international' => '/portal/support',
            'en-us/shipping/freight' => '/portal/support',
            'en-us/shipping/returns' => '/portal/claims',
            'en-us/small-business' => '/portal/register',
            'en-us/service-guide' => '/portal/support',
            'en-us/shipping/hold-at-location' => '/portal/locations',
            'en-us/office' => '/office',
        ];
        $appKey = preg_replace('#\.html$#', '', $path);
        if (isset($appPages[$appKey])) {
            return redirect($appPages[$appKey]);
        }

        return null;
    }

    /**
     * The crawler stored tiny "Redirecting..." pages for URLs that FedEx moved.
     * Serving them as-is would show a dead page (the meta refresh points at
     * fedex.com paths), so translate the refresh into a local 302 when the
     * destination exists locally.
     */
    private function redirectStub(string $file): ?RedirectResponse
    {
        if (! $this->localizer()->isHtmlFile($file) || filesize($file) > 4096) {
            return null;
        }
        $html = (string) file_get_contents($file);
        if (! preg_match('#<meta[^>]*http-equiv\s*=\s*["\']refresh["\'][^>]*content\s*=\s*["\'][^"\']*url=([^"\']+)["\']#i', $html, $m)) {
            return null;
        }
        $target = trim($m[1]);
        if ($target === '' || str_starts_with($target, '//') || preg_match('#^https?://#i', $target)) {
            return null;
        }

        // Scraper stored host-style paths such as /www.office.fedex.com/.
        if (preg_match('#^/(www\.office\.fedex\.com|digital-blog\.fedex\.com|page\.message\.fedex\.com|image\.message\.fedex\.com)(/.*)?$#i', $target, $tm)) {
            $host = strtolower($tm[1]);
            $rest = $tm[2] ?? '/';
            if ($host === 'www.office.fedex.com') {
                return redirect('/office');
            }
            $target = '/_mirror/' . $host . $rest;
        }

        if ($this->localizer()->resolveRequestPath(ltrim($target, '/')) !== null || $this->isAppPath($target)) {
            return redirect($target);
        }
        return null;
    }

    /** Paths implemented by our own routes (for "is redirect target local?"). */
    private function isAppPath(string $path): bool
    {
        foreach ([
            '/portal', '/office', '/register', '/secure-login', '/login', '/admin', '/staff', '/user',
            '/fedextrack', '/wtrk', '/shippingplus', '/forgot-login-password', '/forgot-password',
            '/reset-password', '/fdmenrollment', '/local', '/find-location', '/en-us/tracking',
            '/en-us/shipping/drop-off-package', '/en-us/shippingplus', '/t/',
        ] as $prefix) {
            if ($path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Local stand-ins for referenced-but-not-crawled assets. Only well-known
     * asset namespaces are handled; a page URL never falls into this path.
     */
    private function missingAssetResponse(string $path): ?Response
    {
        $p = ltrim(str_replace('\\', '/', $path), '/');
        if (str_contains($p, '..')) {
            return null;
        }
        $headers = [
            'Cache-Control' => 'public, max-age=604800',
            'X-Mirror-Localized' => '1',
            'Access-Control-Allow-Origin' => '*',
        ];

        // Analytics / beacon stub scripts referenced by every mirror page.
        if (preg_match('#^portal-assets/stubs/[^/]+\.js$#i', $p)) {
            return response('/* local stub: analytics neutralised */', 200, $headers + ['Content-Type' => 'text/javascript; charset=UTF-8']);
        }

        $assetPrefixes = [
            'I22OPSFM/', 'content/dam/', 'media/', 'etc.clientlibs/', 'static/', 'images/', 'fonts/',
            'assets/', 'libs/', 'js/', 'css/', 'portal-assets/', 'shipadmin/common/',
        ];
        $isAsset = false;
        foreach ($assetPrefixes as $prefix) {
            if (str_starts_with($p, $prefix)) {
                $isAsset = true;
                break;
            }
        }
        if (! $isAsset) {
            return null;
        }

        $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION));
        if (in_array($ext, ['js', 'mjs'], true)) {
            return response('/* local stub: missing script neutralised */', 200, $headers + ['Content-Type' => 'text/javascript; charset=UTF-8']);
        }
        if ($ext === 'css') {
            return response('/* local stub: missing stylesheet neutralised */', 200, $headers + ['Content-Type' => 'text/css; charset=UTF-8']);
        }
        if (str_starts_with($p, 'I22OPSFM/') || in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp'], true)) {
            // 1x1 transparent SVG placeholder; browsers render it in <img> without
            // any network request beyond this local response.
            return response(
                '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1" viewBox="0 0 1 1"><rect width="1" height="1" fill="none"/></svg>',
                200,
                $headers + ['Content-Type' => 'image/svg+xml']
            );
        }
        return null;
    }

    private function localizedResponse(string $content, string $mime): Response
    {
        if ($mime === 'text/html; charset=UTF-8') {
            $content = $this->localizer->localizeHtml($content);
        }

        return response($content, 200, [
            'Content-Type' => $mime,
            // Localised mirror output is static for the life of the crawl.
            'Cache-Control' => 'public, max-age=604800',
            'X-Mirror-Localized' => '1',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    private function fileResponse(string $absolutePath): BinaryFileResponse
    {
        return response()->file($absolutePath, [
            'Content-Type' => $this->localizer()->contentTypeFor($absolutePath),
            // Mirror assets are scraped once and immutable from the app's POV.
            'Cache-Control' => 'public, max-age=604800, immutable',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}

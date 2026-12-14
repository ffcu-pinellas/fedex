<?php

namespace App\Services;

/**
 * Makes the crawled FedEx mirror (fedex-mirror/) fully local.
 *
 * The mirror was scraped from www.fedex.com / www.office.fedex.com / CDNs, so
 * the raw HTML/CSS/JS still points at external hosts. This service:
 *
 *   - resolves a request path to a file inside fedex-mirror/ (including
 *     directory index.html, `<path>.html`, `_mirror/<host>/...` prefixes and
 *     query-string crawl aliases recorded in manifest.jsonl),
 *   - rewrites absolute and protocol-relative external URLs to local
 *     equivalents wherever the asset exists in the mirror,
 *   - neutralises everything that cannot be made local (third-party analytics,
 *     beacons, Google Maps, unmapped scripts/iframes/fonts) so the browser can
 *     never issue a request to FedEx or a CDN,
 *   - injects a small runtime network guard into served HTML as defence in
 *     depth for inline scripts that still build external URLs at runtime.
 *
 * It deliberately never touches our own app routes: only mirror files pass
 * through here.
 */
class MirrorLocalizer
{
    /** Host folders inside fedex-mirror/ (contain a dot). */
    private array $hosts;

    /** manifest.jsonl maps (loaded lazily). */
    private ?array $manifestUrl = null;
    private ?array $manifestFile = null;
    private ?array $manifestHostPath = null;

    /** Attempted third-party services: never rewritten, always neutralised. */
    private const BLOCKED_HOSTS = [
        'maps.googleapis.com',
        'maps.gstatic.com',
        'fonts.googleapis.com',
        'fonts.gstatic.com',
        'www.googletagmanager.com',
        'www.google-analytics.com',
        'google-analytics.com',
        'ssl.google-analytics.com',
        'www.google.com',
        'www.googletagservices.com',
        'pagead2.googlesyndication.com',
        'securepubads.g.doubleclick.net',
        'stats.g.doubleclick.net',
        'connect.facebook.net',
        'analytics.cloud.coveo.com',
        'platform.cloud.coveo.com',
        'static.cloud.coveo.com',
        'logx.optimizely.com',
        'cdn.optimizely.com',
        'config.optimizely.com',
        'pdx-col.eum-appdynamics.com',
        'col.eum-appdynamics.com',
        'cdn.appdynamics.com',
        'js.datadome.co',
        'dok.js-cdn.dynatrace.com',
        'js-agent.newrelic.com',
        'bam.nr-data.net',
        'web.cmp.usercentrics.eu',
        'app.usercentrics.eu',
        'consent-api.service.consent.usercentrics.eu',
        'survey.us.confirmit.com',
        'sanalytics.adobe.io',
        'assets.adobedtm.com',
        'ns.adobe.com',
        'magento-ds.com',
        'livesearch-metrics.magento-ds.com',
        'snap.licdn.com',
        'px.ads.linkedin.com',
        'bat.bing.com',
        'cdn.jsdelivr.net',
        'ajax.googleapis.com',
        'www.google.com/recaptcha',
        'www.recaptcha.net',
    ];

    /** Hosts that never fetch and must survive inline script neutralisation. */
    private const SAFE_INLINE_HOSTS = [
        'www.w3.org',
        'w3.org',
        'schema.org',
        'www.schema.org',
    ];

    /** Inline-script markers that identify analytics / beacons / CMP bootstraps. */
    private const INLINE_BLOCK_MARKERS = [
        'googletagmanager',
        'google-analytics',
        'gtag(',
        '_satellite',
        'adobedtm',
        'adrum',
        'appdynamics',
        'datadome',
        'dynatrace',
        'newrelic',
        'nr-data.net',
        'optimizely',
        'usercentrics',
        'confirmit',
        'coveo',
        'fbevents.js',
        'fbq(',
        'doubleclick',
        'magento-ds',
        'livesearch-metrics',
        'eum-appdynamics',
    ];

    /** Transparent 1x1 GIF used to stub images that cannot be localised. */
    private const BLANK_GIF = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** Runtime network guard: blocks external fetch/XHR/beacon/image loads in served pages. */
    private const NETWORK_GUARD_JS = <<<'JS'
(function(){var H=location.hostname,S=['127.0.0.1','localhost','::1'];function X(u){try{var m=String(u||'').match(/^(?:https?:)?\/\/([^\/:?#]+)/i);if(!m)return false;var h=m[1].toLowerCase();return h!==H&&S.indexOf(h)<0;}catch(e){return false;}}var f=window.fetch;if(typeof f==='function'){window.fetch=function(u){var t=(u&&typeof u==='object'&&'url'in u)?u.url:u;if(X(t))return Promise.reject(new Error('mirror: blocked external request'));return f.apply(this,arguments);};}try{var o=XMLHttpRequest.prototype.open;XMLHttpRequest.prototype.open=function(m,u){if(X(u)){this.__mirrorBlocked=1;u='data:,';}return o.apply(this,arguments);};}catch(e){}if(navigator.sendBeacon){var b=navigator.sendBeacon.bind(navigator);navigator.sendBeacon=function(u,d){return X(u)?false:b(u,d);};}try{var d=Object.getOwnPropertyDescriptor(HTMLImageElement.prototype,'src');if(d&&d.set){Object.defineProperty(HTMLImageElement.prototype,'src',{set:function(v){if(X(v))return;return d.set.call(this,v);},get:d.get});}}catch(e){}try{var sa=Element.prototype.setAttribute;Element.prototype.setAttribute=function(n,v){n=String(n).toLowerCase();if((n==='src'||n==='poster')&&X(v))return;if(n==='href'&&this.tagName==='LINK'&&X(v))return;return sa.apply(this,arguments);};}catch(e){}})();
JS;

    /** Same guard embedded in <head> of localised HTML pages. */
    private const NETWORK_GUARD = '<script>' . self::NETWORK_GUARD_JS . '</script>';

    public function __construct(private string $mirrorRoot)
    {
        $this->mirrorRoot = rtrim(str_replace('\\', '/', $mirrorRoot), '/');
        $hosts = [];
        foreach (scandir($this->mirrorRoot) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (is_dir($this->mirrorRoot . '/' . $entry) && str_contains($entry, '.')) {
                $hosts[] = $entry;
            }
        }
        sort($hosts);
        $this->hosts = $hosts;
    }

    public function mirrorRoot(): string
    {
        return $this->mirrorRoot;
    }

    public function isMirroredHost(string $host): bool
    {
        return in_array(strtolower($host), $this->hosts, true);
    }

    public function isBlockedHost(string $host): bool
    {
        $host = strtolower($host);
        foreach (self::BLOCKED_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                return true;
            }
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Resolution: request path -> mirror file
    // -----------------------------------------------------------------------

    /**
     * Resolve a request path (no query string) to an absolute file inside the
     * mirror. Supports:
     *   - `_mirror/<host>/<path>` prefixed requests for non-fedex.com hosts,
     *   - exact files, directory index.html and `<path>.html`,
     *   - manifest lookups for query-string crawl aliases.
     */
    public function resolveRequestPath(string $path, ?string $query = null): ?string
    {
        $path = str_replace('\\', '/', $path);
        if (str_contains($path, '..') || str_starts_with($path, '/')) {
            return null;
        }
        $trailingSlash = $path === '' || str_ends_with($path, '/');
        $path = trim($path, '/');

        if ($path === '') {
            return $this->fileInMirror('index.html');
        }

        // Explicit non-fedex.com host prefix.
        if (str_starts_with($path, '_mirror/')) {
            $rest = substr($path, strlen('_mirror/'));
            $segments = explode('/', $rest, 2);
            $host = $segments[0] ?? '';
            $sub = $segments[1] ?? '';
            if (! $this->isMirroredHost($host)) {
                return null;
            }
            return $this->resolveRelative($host . '/' . ltrim($sub, '/'), $sub === '' || str_ends_with($sub, '/'), $query, $host);
        }

        // Direct path (shared top-level assets such as portal-assets/).
        $direct = $this->resolveRelative($path, $trailingSlash, $query, null);
        if ($direct) {
            return $direct;
        }

        // Inside every mirrored host folder.
        foreach ($this->hosts as $host) {
            $found = $this->resolveRelative($host . '/' . $path, $trailingSlash, $query, $host);
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Try a mirror-relative path: exact file, then /index.html, then .html.
     */
    private function resolveRelative(string $rel, bool $trailingSlash, ?string $query, ?string $host): ?string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '') {
            return null;
        }
        $candidates = [];
        if ($trailingSlash) {
            $candidates[] = $rel . 'index.html';
            $candidates[] = rtrim($rel, '/');
        } else {
            $candidates[] = $rel;
            $candidates[] = $rel . '.html';
            $candidates[] = $rel . '/index.html';
        }
        if ($host !== null && $query !== null && $query !== '') {
            $original = 'https://' . $rel . '?' . $query;
            $manifest = $this->manifestUrl();
            if (isset($manifest[$original])) {
                array_unshift($candidates, $manifest[$original]);
            }
        }
        foreach ($candidates as $candidate) {
            $file = $this->fileInMirror($candidate);
            if ($file) {
                return $file;
            }
        }
        // manifest fallback on host+path (query stripped)
        if ($host !== null) {
            $manifest = $this->manifestHostPath();
            foreach ($candidates as $candidate) {
                if (isset($manifest[$candidate])) {
                    $file = $this->fileInMirror($manifest[$candidate]);
                    if ($file) {
                        return $file;
                    }
                }
            }
        }
        return null;
    }

    /** Validate that a mirror-relative path is a real file inside the mirror. */
    private function fileInMirror(string $rel): ?string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '') {
            return null;
        }
        $abs = $this->mirrorRoot . '/' . $rel;
        $real = realpath($abs);
        if (! $real || ! is_file($real)) {
            return null;
        }
        $root = realpath($this->mirrorRoot);
        if (! $root || ! str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $real;
    }

    // -----------------------------------------------------------------------
    // Resolution: absolute external URL -> local URL
    // -----------------------------------------------------------------------

    /**
     * Map an absolute/protocol-relative external URL to a local app URL when a
     * mirrored copy exists; null otherwise.
     */
    public function localUrlFor(string $url, ?string $query = null): ?string
    {
        $url = trim($url);
        if (! self::isAbsoluteUrl($url)) {
            return null;
        }
        $host = self::urlHost($url);
        if ($host === '' || self::isLocalHost($host) || $this->isBlockedHost($host)) {
            return null;
        }
        $parts = self::splitUrl($url);
        $path = $parts['path'];
        $query = $parts['query'] !== '' ? $parts['query'] : null;

        if ($this->isMirroredHost($host)) {
            $found = $this->resolveRelative($host . '/' . ltrim($path, '/'), str_ends_with($path, '/'), $query, $host);
            if ($found) {
                return $this->localUrlForFile($found, $query);
            }
        }
        // Shared top-level assets (portal-assets, images, ...).
        $found = $this->resolveRelative(ltrim($path, '/'), str_ends_with($path, '/'), $query, null);
        if ($found) {
            return $this->localUrlForFile($found, $query);
        }
        return null;
    }

    /** Local app URL for a mirror file. */
    public function localUrlForFile(string $absolutePath, ?string $query = null): string
    {
        $root = realpath($this->mirrorRoot) ?: $this->mirrorRoot;
        $rel = str_replace('\\', '/', $absolutePath);
        if (str_starts_with($rel, $root . '/')) {
            $rel = substr($rel, strlen($root) + 1);
        }
        $segments = explode('/', $rel, 2);
        $host = $segments[0] ?? '';
        $rest = $segments[1] ?? '';

        $suffix = ($query !== null && $query !== '') ? '?' . $query : '';

        if ($this->isMirroredHost($host)) {
            if ($host === 'www.fedex.com') {
                return $this->pageAwarePath($rest) . $suffix;
            }
            return '/_mirror/' . $host . '/' . ltrim($this->pageAwarePath($rest), '/') . $suffix;
        }
        return '/' . ltrim($rel, '/') . $suffix;
    }

    /** index.html -> its directory URL; everything else unchanged. */
    private function pageAwarePath(string $rel): string
    {
        $rel = ltrim($rel, '/');
        if ($rel === 'index.html') {
            return '/';
        }
        if (str_ends_with($rel, '/index.html')) {
            return '/' . substr($rel, 0, -strlen('index.html'));
        }
        return '/' . $rel;
    }

    // -----------------------------------------------------------------------
    // HTML localisation
    // -----------------------------------------------------------------------

    public function localizeHtml(string $html): string
    {
        // 1. Decode only URL-shaped HTML entity runs (office pages escaped their
        //    asset URLs as https&#x3A;&#x2F;&#x2F;...); leave all other entities
        //    untouched so text/script content cannot change meaning.
        $html = preg_replace_callback(
            '~(?:\bhttps?)(?:(?:&#x3A;)|(?:&#58;)|:)(?:(?:&#x2F;)|(?:&#47;)|/){2}[^\s"\'<>]*~i',
            function (array $m): string {
                $decoded = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return preg_match('~^https?://~i', $decoded) ? $decoded : $m[0];
            },
            $html
        ) ?? $html;

        // 2. <base href="https://..."> would make every relative URL external.
        $html = preg_replace_callback('#<base\b([^>]*)>#is', function (array $m): string {
            if (preg_match('#\bhref\s*=\s*(["\'])(.*?)\1#is', $m[1], $hm) && self::isAbsoluteUrl($hm[2])) {
                return '';
            }
            return $m[0];
        }, $html) ?? $html;

        // 3. External <script src> -> local JS when present, otherwise inert.
        $html = preg_replace_callback('#<script\b([^>]*?)\bsrc\s*=\s*(["\'])(.*?)\2([^>]*)>#is', function (array $m): string {
            $url = $m[3];
            $tagAttrs = $m[1] . $m[4];
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localScriptUrl($url);
            if ($local !== null) {
                return '<script' . $m[1] . 'src="' . self::attr($local) . '"' . $m[4] . '>';
            }
            return '<script type="text/plain" data-blocked-src="' . self::attr($url) . '"' . $tagAttrs . '>';
        }, $html) ?? $html;

        // 4. <link> tags (stylesheets, icons, preconnect/dns-prefetch hints).
        $html = preg_replace_callback('#<link\b([^>]*)>#is', function (array $m): string {
            $attrs = $m[1];
            if (! preg_match('#\bhref\s*=\s*(["\'])(.*?)\1#is', $attrs, $hm)) {
                return $m[0];
            }
            $url = trim($hm[2]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $rel = '';
            if (preg_match('#\brel\s*=\s*(["\'])(.*?)\1#is', $attrs, $rm)) {
                $rel = strtolower(trim($rm[2]));
            }
            $local = $this->localLinkUrl($url, $rel);
            if ($local !== null) {
                $newAttrs = str_replace($hm[0], 'href="' . self::attr($local) . '"', $attrs);
                return '<link' . $newAttrs . '>';
            }
            if (preg_match('#\b(stylesheet|icon|apple-touch-icon|manifest|preload|modulepreload|prefetch|preconnect|dns-prefetch)\b#', $rel)) {
                if (in_array($rel, ['preconnect', 'dns-prefetch'], true) || str_contains($rel, 'prefetch')) {
                    return ''; // network hint only
                }
                if (str_contains($rel, 'stylesheet')) {
                    return '<link rel="stylesheet" href="data:text/css," data-blocked-href="' . self::attr($url) . '">';
                }
                return '';
            }
            return $m[0]; // canonical/alternate metadata: not fetched
        }, $html) ?? $html;

        // 5. Images / media / iframes / embeds / objects.
        $html = $this->localizeMediaTags($html);

        // 6. srcset attributes.
        $html = preg_replace_callback('#\bsrcset\s*=\s*(["\'])(.*?)\1#is', function (array $m): string {
            $kept = [];
            $blocked = [];
            foreach (explode(',', $m[2]) as $candidate) {
                $candidate = trim($candidate);
                if ($candidate === '') {
                    continue;
                }
                $pieces = preg_split('/\s+/', $candidate, 2);
                $url = $pieces[0] ?? '';
                $descriptor = $pieces[1] ?? '';
                if (! self::isAbsoluteUrl($url)) {
                    $kept[] = $candidate;
                    continue;
                }
                $local = $this->localUrlFor($url);
                if ($local !== null && $this->isImageLike($local)) {
                    $kept[] = trim($local . ' ' . $descriptor);
                } else {
                    $blocked[] = $url;
                }
            }
            if (! $kept) {
                return 'srcset="' . self::BLANK_GIF . '" data-blocked-src="' . self::attr(implode(' ', $blocked)) . '"';
            }
            return 'srcset="' . self::attr(implode(', ', $kept)) . '"';
        }, $html) ?? $html;

        // 7. Inline style attributes and <style> blocks: localise url(...).
        $html = preg_replace_callback('#(<style\b[^>]*>)(.*?)(</style>)#is', function (array $m): string {
            return $m[1] . $this->localizeCss($m[2]) . $m[3];
        }, $html) ?? $html;
        $html = preg_replace_callback('#\bstyle\s*=\s*(["\'])(.*?)\1#is', function (array $m): string {
            return 'style="' . $this->localizeCss($m[2]) . '"';
        }, $html) ?? $html;

        // 8. Anchors / forms / meta refresh.
        //    Anchor links to FedEx pages are rewritten locally so navigation
        //    never leaves the mirror. Third-party navigation links (social,
        //    app stores, partners) are left as normal links: they are not fetch
        //    refs and only go external when the user explicitly clicks them.
        $html = preg_replace_callback('#<a\b([^>]*?)\bhref\s*=\s*(["\'])(.*?)\2([^>]*)>#is', function (array $m): string {
            $url = trim($m[3]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localUrlFor($url);
            if ($local !== null) {
                return '<a' . $m[1] . 'href="' . self::attr($local) . '"' . $m[4] . '>';
            }
            // A FedEx/CDN page we did not crawl: stay local instead of sending
            // the visitor to the live site.
            if ($this->isMirroredHost(self::urlHost($url))) {
                return '<a' . $m[1] . 'href="#" data-external-href="' . self::attr($url) . '"' . $m[4] . '>';
            }
            // Protocol-relative path with no real host (e.g. //fedextrack/?...):
            // the scraper dropped the leading slash; treat it as a local path.
            if (str_starts_with($url, '//') && ! str_contains(self::urlHost($url), '.')) {
                // //fedextrack/?x -> /fedextrack/?x (host segment is really the path).
                return '<a' . $m[1] . 'href="' . self::attr('/' . substr($url, 2)) . '"' . $m[4] . '>';
            }
            return $m[0];
        }, $html) ?? $html;

        // Hidden inputs carrying API endpoints (Coveo search, lvScripts JSON, ...)
        // are fetched by page JS; blank or sanitise them so no external API can
        // be called.
        $html = preg_replace_callback('#<input\b([^>]*)>#is', function (array $m): string {
            if (! preg_match('#\bvalue\s*=\s*(["\'])(.*?)\1#is', $m[1], $vm)) {
                return $m[0];
            }
            $raw = $vm[2];
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (self::isAbsoluteUrl(trim($decoded))) {
                $url = trim($decoded);
                $local = $this->localUrlFor($url);
                $replacement = $local !== null
                    ? 'value="' . self::attr($local) . '"'
                    : 'value="" data-blocked-value="' . self::attr($url) . '"';
                return '<input' . str_replace($vm[0], $replacement, $m[1]) . '>';
            }
            if (stripos($decoded, 'http') === false) {
                return $m[0];
            }
            // Entity-escaped JSON config (e.g. {"lvScripts":["https://maps..."]}).
            $sanitized = preg_replace_callback('#https?://[^\s"\'<>\\\\]+#i', function (array $um): string {
                $local = $this->localUrlFor($um[0]);
                if ($local !== null) {
                    return $local;
                }
                if (preg_match('~\.(?:png|jpe?g|gif|webp|avif|svg|ico)(?:[?#]|$)~i', $um[0])) {
                    return self::BLANK_GIF;
                }
                return '#';
            }, $decoded) ?? $decoded;
            if ($sanitized === $decoded) {
                return $m[0];
            }
            return '<input' . str_replace($vm[0], 'value="' . self::attr($sanitized) . '"', $m[1]) . '>';
        }, $html) ?? $html;

        $html = preg_replace_callback('#<form\b([^>]*)>#is', function (array $m): string {
            if (! preg_match('#\baction\s*=\s*(["\'])(.*?)\1#is', $m[1], $am)) {
                return $m[0];
            }
            $url = trim($am[2]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localUrlFor($url);
            $replacement = $local !== null
                ? 'action="' . self::attr($local) . '"'
                : 'action="#" data-blocked-action="' . self::attr($url) . '" onsubmit="return false"';
            return '<form' . str_replace($am[0], $replacement, $m[1]) . '>';
        }, $html) ?? $html;

        $html = preg_replace_callback('#<meta\b[^>]*http-equiv\s*=\s*(["\'])refresh\1[^>]*>#is', function (array $m): string {
            if (preg_match('#content\s*=\s*(["\'])(.*?)\1#is', $m[0], $cm) && preg_match('#url\s*=\s*([^;]+)#i', $cm[2], $um)) {
                $url = trim($um[1], " \t\"'");
                if (self::isAbsoluteUrl($url) && $this->localUrlFor($url) === null) {
                    return '';
                }
            }
            return $m[0];
        }, $html) ?? $html;

        // 9. Metadata URLs (og:image, twitter:image, canonical ...).
        $html = preg_replace_callback('#<meta\b([^>]*\bcontent\s*=\s*(["\'])(.*?)\2[^>]*)>#is', function (array $m): string {
            $url = trim($m[3]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localUrlFor($url);
            $replacement = $local ?? '/';
            return '<meta' . str_replace($m[2] . $m[3] . $m[2], self::attr($replacement), $m[1]) . '>';
        }, $html) ?? $html;

        // 10. JSON-LD: rewrite absolute FedEx URLs to local paths (keep schema.org).
        $html = preg_replace_callback('#(<script\b[^>]*type\s*=\s*(["\'])application/ld\+json\2[^>]*>)(.*?)(</script>)#is', function (array $m): string {
            $body = preg_replace_callback('#https?://[^\s"\'<>\\\\]+#i', function (array $um): string {
                $local = $this->localUrlFor($um[0]);
                return $local !== null ? $local : $um[0];
            }, $m[3]) ?? $m[3];
            return $m[1] . $body . $m[4];
        }, $html) ?? $html;

        // 10b. JSON config blocks (e.g. the smart-banner config with app-store
        //      images/URLs): never let JS read an external URL out of them.
        $html = preg_replace_callback('#(<script\b[^>]*type\s*=\s*(["\'])application/json\2[^>]*>)(.*?)(</script>)#is', function (array $m): string {
            $body = preg_replace_callback('#https?://[^\s"\'<>\\\\]+#i', function (array $um): string {
                $local = $this->localUrlFor($um[0]);
                if ($local !== null) {
                    return $local;
                }
                if (preg_match('~\.(?:png|jpe?g|gif|webp|avif|svg|ico)(?:[?#]|$)~i', $um[0])) {
                    return self::BLANK_GIF;
                }
                return '#';
            }, $m[3]) ?? $m[3];
            return $m[1] . $body . $m[4];
        }, $html) ?? $html;

        // 11. Inline scripts: neutralise analytics/beacons that would fetch.
        $html = preg_replace_callback('#<script\b([^>]*)>(.*?)</script>#is', function (array $m): string {
            $attrs = $m[1];
            if (stripos($attrs, 'src=') !== false || stripos($attrs, 'data-blocked-src') !== false
                || preg_match('#application/(?:ld\+json|json)#i', $attrs)) {
                return $m[0];
            }
            if ($this->inlineScriptMustBeBlocked($m[2])) {
                return '<script type="text/plain" data-blocked-src="inline-analytics"' . $attrs . '>';
            }
            // Rewrite any absolute mirrored-host URL left in executable JS.
            $body = preg_replace_callback('#https?://[^\s"\'<>\\\\]+#i', function (array $um): string {
                $local = $this->localUrlFor($um[0]);
                return $local !== null ? $local : $um[0];
            }, $m[2]) ?? $m[2];
            return '<script' . $attrs . '>' . $body . '</script>';
        }, $html) ?? $html;

        // 12. Defence in depth: block runtime external fetches.
        if (stripos($html, '<head') !== false) {
            $html = preg_replace('#<head\b[^>]*>#i', '$0' . self::NETWORK_GUARD, $html, 1) ?? $html;
        } else {
            $html = self::NETWORK_GUARD . $html;
        }

        return $html;
    }

    private function localizeMediaTags(string $html): string
    {
        // iframes / embeds / objects that cannot be localised are removed whole.
        $html = preg_replace_callback('#<iframe\b([^>]*)>.*?</iframe>#is', function (array $m): string {
            if (preg_match('#\bsrc\s*=\s*(["\'])(.*?)\1#is', $m[1], $sm) && self::isAbsoluteUrl($sm[2])) {
                return $this->localUrlFor($sm[2]) !== null
                    ? '<iframe' . str_replace($sm[0], 'src="' . self::attr((string) $this->localUrlFor($sm[2])) . '"', $m[1]) . '></iframe>'
                    : '<!-- blocked external iframe -->';
            }
            return $m[0];
        }, $html) ?? $html;

        $html = preg_replace_callback('#<(embed|object)\b([^>]*?)(?:\bsrc|\bdata)\s*=\s*(["\'])(.*?)\4([^>]*)>#is', function (array $m): string {
            $url = trim($m[4]);
            if (self::isAbsoluteUrl($url)) {
                return '<!-- blocked external embed -->';
            }
            return $m[0];
        }, $html) ?? $html;

        // src / poster attributes on media elements.
        $html = preg_replace_callback('#<(img|source|video|audio|track|input)\b([^>]*?)\b(src|poster)\s*=\s*(["\'])(.*?)\4([^>]*)>#is', function (array $m): string {
            $url = trim($m[5]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localUrlFor($url);
            if ($local !== null) {
                $tag = '<' . $m[1] . $m[2] . $m[3] . '="' . self::attr($local) . '"' . $m[6] . '>';
                return $tag;
            }
            $attr = $m[3];
            $stub = $attr === 'poster' ? self::BLANK_GIF : self::BLANK_GIF;
            return '<' . $m[1] . $m[2] . $attr . '="' . $stub . '" data-blocked-src="' . self::attr($url) . '"' . $m[6] . '>';
        }, $html) ?? $html;

        return $html;
    }

    /** External script URL -> local URL, only when the mirror holds real JS. */
    private function localScriptUrl(string $url): ?string
    {
        $host = self::urlHost($url);
        if ($this->isBlockedHost($host)) {
            return null;
        }
        $local = $this->localUrlFor($url);
        if ($local === null) {
            return null;
        }
        if (! $this->isJsLike($local)) {
            return null;
        }
        return $local;
    }

    /** External <link href> -> local URL, only when appropriate for the rel. */
    private function localLinkUrl(string $url, string $rel): ?string
    {
        $local = $this->localUrlFor($url);
        if ($local === null) {
            return null;
        }
        if (str_contains($rel, 'stylesheet') && ! $this->isCssLike($local)) {
            return null;
        }
        if (str_contains($rel, 'icon') && ! $this->isImageLike($local)) {
            return null;
        }
        return $local;
    }

    private function inlineScriptMustBeBlocked(string $body): bool
    {
        foreach (self::INLINE_BLOCK_MARKERS as $marker) {
            if (stripos($body, $marker) !== false) {
                return true;
            }
        }
        if (preg_match_all('#(?:https?:)?//([a-z0-9\.\-]+)#i', $body, $m)) {
            foreach (array_unique(array_map('strtolower', $m[1])) as $host) {
                if (self::isLocalHost($host) || in_array($host, self::SAFE_INLINE_HOSTS, true)) {
                    continue;
                }
                if ($this->isBlockedHost($host) || ! $this->isMirroredHost($host)) {
                    return true;
                }
            }
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // CSS / JS localisation
    // -----------------------------------------------------------------------

    public function localizeCss(string $css): string
    {
        // url(...) inside CSS values.
        $css = preg_replace_callback('#\burl\(\s*(["\']?)([^)"\']+)\1\s*\)#i', function (array $m): string {
            $url = trim($m[2]);
            if (! self::isAbsoluteUrl($url)) {
                return $m[0];
            }
            $local = $this->localUrlFor($url);
            if ($local !== null && $this->isAssetLike($local)) {
                return 'url("' . $local . '")';
            }
            return 'url("data:,")';
        }, $css) ?? $css;

        // @import "https://..."
        $css = preg_replace_callback('#@import\s+(["\'])([^"\']+)\1#i', function (array $m): string {
            if (! self::isAbsoluteUrl($m[2])) {
                return $m[0];
            }
            $local = $this->localUrlFor($m[2]);
            return $local !== null ? '@import "' . $local . '";' : '/* blocked external @import: ' . $m[2] . ' */';
        }, $css) ?? $css;

        return $css;
    }

    /**
     * JS body localisation: rewrite absolute URLs that map to mirrored static
     * assets, then install the runtime network guard so a script cannot fetch
     * FedEx/CDN endpoints even if it builds the URL at runtime.
     */
    public function localizeJs(string $js): string
    {
        $js = preg_replace_callback(
            '#(["\'])(https?://[^"\']+)\1#i',
            function (array $m): string {
                $local = $this->localUrlFor($m[2]);
                if ($local === null || ! $this->isAssetLike($local)) {
                    return $m[0];
                }
                return $m[1] . $local . $m[1];
            },
            $js
        ) ?? $js;

        return self::NETWORK_GUARD_JS . "\n" . $js;
    }

    // -----------------------------------------------------------------------
    // File classification / content types
    // -----------------------------------------------------------------------

    public function isHtmlFile(string $path): bool
    {
        return (bool) preg_match('/\.(html?)$/i', $path);
    }

    public function isCssFile(string $path): bool
    {
        return (bool) preg_match('/\.css$/i', $path);
    }

    public function isJsFile(string $path): bool
    {
        return (bool) preg_match('/\.(js|mjs)$/i', $path);
    }

    public function contentTypeFor(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=UTF-8',
            'js', 'mjs' => 'text/javascript; charset=UTF-8',
            'json' => 'application/json',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'eot' => 'application/vnd.ms-fontobject',
            'ico' => 'image/x-icon',
            'pdf' => 'application/pdf',
            'xml' => 'application/xml',
            'txt' => 'text/plain; charset=UTF-8',
            'html', 'htm' => 'text/html; charset=UTF-8',
            default => 'application/octet-stream',
        };
    }

    private function isJsLike(?string $localUrl): bool
    {
        if ($localUrl === null) {
            return false;
        }
        if (preg_match('/\.(js|mjs)(?:[?#]|$)/i', $localUrl)) {
            return true;
        }
        return false;
    }

    private function isCssLike(?string $localUrl): bool
    {
        return $localUrl !== null && (bool) preg_match('/\.css(?:[?#]|$)/i', $localUrl);
    }

    private function isImageLike(?string $localUrl): bool
    {
        return $localUrl !== null && (bool) preg_match('/\.(png|jpe?g|gif|webp|avif|svg|ico|bmp)(?:[?#]|$)/i', $localUrl);
    }

    private function isAssetLike(?string $localUrl): bool
    {
        return $localUrl !== null && (bool) preg_match('/\.(png|jpe?g|gif|webp|avif|svg|ico|bmp|woff2?|ttf|otf|eot|css|js|mjs)(?:[?#]|$)/i', $localUrl);
    }

    // -----------------------------------------------------------------------
    // Static helpers
    // -----------------------------------------------------------------------

    public static function isAbsoluteUrl(string $url): bool
    {
        return (bool) preg_match('#^(?:https?:)?//#i', trim($url));
    }

    public static function urlHost(string $url): string
    {
        $url = preg_replace('#^(?:https?:)?//#i', '', trim($url));
        $host = preg_split('#[/?\#]#', $url)[0] ?? '';
        return strtolower(preg_replace('#:\d+$#', '', $host) ?? '');
    }

    public static function isLocalHost(string $host): bool
    {
        $host = strtolower($host);
        return in_array($host, ['127.0.0.1', 'localhost', '::1', ''], true);
    }

    /** @return array{path: string, query: string} */
    public static function splitUrl(string $url): array
    {
        $url = preg_replace('#^(?:https?:)?//#i', '', trim($url));
        $url = explode('#', $url, 2)[0] ?? '';
        $parts = explode('?', $url, 2);
        $hostPath = $parts[0] ?? '';
        $query = $parts[1] ?? '';
        $path = preg_replace('#^[^/]*#', '', $hostPath) ?? '';
        if ($path === '') {
            $path = '/';
        }
        return ['path' => $path, 'query' => $query];
    }

    private static function attr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // -----------------------------------------------------------------------
    // Manifest caches
    // -----------------------------------------------------------------------

    private function loadManifest(): void
    {
        if ($this->manifestUrl !== null) {
            return;
        }
        $this->manifestUrl = [];
        $this->manifestFile = [];
        $this->manifestHostPath = [];
        $path = $this->mirrorRoot . '/manifest.jsonl';
        if (! is_file($path)) {
            return;
        }
        $fh = fopen($path, 'r');
        if (! $fh) {
            return;
        }
        while (($line = fgets($fh)) !== false) {
            $row = json_decode(trim($line), true);
            if (! is_array($row) || empty($row['url']) || empty($row['file'])) {
                continue;
            }
            $file = str_replace('\\', '/', $row['file']);
            $this->manifestUrl[$row['url']] = $file;
            $this->manifestFile[$file] = $row['url'];
            $hostPath = preg_replace('#^https?://#i', '', $row['url']);
            $hostPath = preg_replace('#[?\#].*$#', '', $hostPath);
            if (! isset($this->manifestHostPath[$hostPath])) {
                $this->manifestHostPath[$hostPath] = $file;
            }
        }
        fclose($fh);
    }

    private function manifestUrl(): array
    {
        $this->loadManifest();
        return $this->manifestUrl ?? [];
    }

    private function manifestFile(): array
    {
        $this->loadManifest();
        return $this->manifestFile ?? [];
    }

    private function manifestHostPath(): array
    {
        $this->loadManifest();
        return $this->manifestHostPath ?? [];
    }
}

<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\MirrorLocalizer;
use Illuminate\Http\Request;

/**
 * Renders scraped FedEx informational pages (About, Terms, Service Guide, …)
 * inside our own application shell under /portal/info/{path}.
 *
 * The content is the locally scraped FedEx page body (assets served locally,
 * links pointing at local routes) wrapped in our header/footer and own URL
 * space, so no raw `/en-us/*.html` mirror pages are linked or served in the
 * navigation. Direct mirror URLs are redirected here by Apache.
 */
class InfoController extends Controller
{
    public function show(Request $request, string $path = '')
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        abort_if($path === '' || str_contains($path, '..') || str_starts_with($path, '/'), 404);
        // Only informational slugs; never expose shell/asset files here.
        abort_if(preg_match('#\.(php|js|css|json|xml|png|jpe?g|gif|svg|webp|woff2?|ttf|ico)$#i', $path) === 1, 404);

        $base = base_path('fedex-mirror/www.fedex.com/en-us');
        $file = null;
        foreach (["{$base}/{$path}.html", "{$base}/{$path}/index.html"] as $candidate) {
            if (is_file($candidate)) {
                $file = $candidate;
                break;
            }
        }
        abort_if($file === null, 404);

        $html = (string) file_get_contents($file);

        // Crawled "Redirecting…" stubs: follow local targets inside the app, and
        // show a friendly page for content that cannot be served offline (blog).
        if (strlen($html) < 6000
            && preg_match('#<meta[^>]*http-equiv=["\']refresh["\'][^>]*content=["\'][^"\']*url=([^"\']+)["\']#i', $html, $rm)) {
            $target = trim($rm[1]);
            if (str_starts_with($target, '/en-us/')) {
                $slug = trim((string) preg_replace('#^/en-us/|\.html$#', '', $target), '/');
                if ($slug !== '' && ! str_contains($slug, '..')) {
                    return redirect('/portal/info/' . $slug);
                }
            }
            if (str_contains($target, 'digital-blog')) {
                return response()->view('public.info-unavailable', [
                    'title' => 'FedEx Blog',
                    'crumb' => 'FedEx Blog',
                ]);
            }
            if (str_starts_with($target, '/') && ! str_starts_with($target, '//')) {
                return redirect($target);
            }

            return response()->view('public.info-unavailable', [
                'title' => 'FedEx',
                'crumb' => 'Page moved',
            ]);
        }

        $localizer = new MirrorLocalizer(base_path('fedex-mirror'));

        preg_match('#<title>(.*?)</title>#is', $html, $tm);
        $title = trim(html_entity_decode(strip_tags($tm[1] ?? 'FedEx'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($title === '') {
            $title = 'FedEx';
        }

        // Page-specific stylesheets and inline <style> blocks from the scraped
        // page. The shared FedEx design-system CSS is already loaded by the
        // public layout; these add anything page-specific.
        preg_match_all('#<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#i', $html, $lm);
        $styles = [];
        foreach ($lm[0] as $tag) {
            if (preg_match('#href=["\']([^"\']+)["\']#i', $tag, $hm)) {
                $href = html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
                    $href = $localizer->localizeHtml($href);
                }
                if ($href !== '' && ! str_starts_with($href, 'data:')) {
                    $styles[] = $href;
                }
            }
        }
        $styles = array_values(array_unique($styles));

        // Body: everything between the global header and global footer.
        $start = stripos($html, '</header>');
        $end = $start !== false ? stripos($html, '<footer', $start) : false;
        $fragment = ($start !== false && $end !== false && $end > $start)
            ? substr($html, $start + 9, $end - $start - 9)
            : '';
        if (trim($fragment) === '') {
            // Fallback for captures with a different shell: body minus header/footer.
            $bodyStart = stripos($html, '<body');
            $bodyStart = $bodyStart !== false ? strpos($html, '>', $bodyStart) + 1 : 0;
            $fragment = substr($html, $bodyStart);
            $fragment = preg_replace('#<(header|footer|nav)\b[^>]*>.*?</\1>#is', '', $fragment) ?? $fragment;
        }

        // Localise URLs first, then strip executables: scraped page scripts
        // would either be neutralised stubs or noise inside our app shell.
        $fragment = $localizer->localizeHtml($fragment);
        $fragment = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $fragment) ?? $fragment;
        $fragment = preg_replace('#<noscript\b[^>]*>.*?</noscript>#is', '', $fragment) ?? $fragment;

        // Inline <style> blocks from the head (page-specific tweaks).
        preg_match_all('#<style\b[^>]*>.*?</style>#is', $html, $sm);
        $inlineStyles = [];
        foreach ($sm[0] as $styleTag) {
            if (strlen($styleTag) < 250000) {
                $inlineStyles[] = $styleTag;
            }
        }

        // Breadcrumb label: "About FedEx" style from the page's first heading.
        $crumb = $title;
        if (preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $fragment, $h1)) {
            $h1Text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($h1[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($h1Text !== '') {
                $crumb = $h1Text;
            }
        }

        return response()->view('public.info', [
            'title' => $title,
            'crumb' => $crumb,
            'styles' => $styles,
            'inlineStyles' => $inlineStyles,
            'content' => $fragment,
            'sourcePath' => $path,
        ]);
    }
}

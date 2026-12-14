<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Retired in-app renderer for scraped FedEx informational pages.
 *
 * Old /portal/info/{path} links are kept working for backward compatibility and
 * simply 302 to the exact scraped FedEx page at /en-us/{path}.html. The local
 * FedEx mirror is the single source of truth for informational content.
 */
class InfoController extends Controller
{
    public function show(Request $request, string $path = ''): RedirectResponse
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        if ($path === '') {
            return redirect('/', 302);
        }

        abort_if(str_contains($path, '..') || str_starts_with($path, '/'), 404);
        // Only informational slugs; never expose shell/asset files here.
        abort_if(preg_match('#\.(php|js|css|json|xml|png|jpe?g|gif|svg|webp|woff2?|ttf|ico)$#i', $path) === 1, 404);

        $path = (string) preg_replace('#\.html$#', '', $path);

        return redirect('/en-us/' . $path . '.html', 302);
    }
}

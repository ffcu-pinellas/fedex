<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * WebAuthn Relying Party ID must equal (or be a registrable suffix of) the
 * host the browser is actually on. Deriving it from APP_URL broke passkeys
 * in production when APP_URL drifted to "localhost" while the site was
 * served from its real hostname. Unless WEBAUTHN_ID is explicitly set,
 * pin the RP ID to the current request host for every web request.
 */
class SetWebAuthnRpId
{
    public function handle(Request $request, Closure $next): Response
    {
        if (empty(config('webauthn.relying_party.id')) && $request->getHost()) {
            config(['webauthn.relying_party.id' => $request->getHost()]);
        }

        return $next($request);
    }
}

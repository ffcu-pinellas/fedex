<?php

namespace App\Http\Controllers\WebAuthn;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use Laragear\WebAuthn\Http\Requests\AssertedRequest;
use Laragear\WebAuthn\Http\Requests\AssertionRequest;

use function response;

class WebAuthnLoginController
{
    /**
     * Returns the challenge to assertion.
     */
    public function options(AssertionRequest $request): Responsable
    {
        return $request->toVerify($request->validate(['email' => 'sometimes|email|string']));
    }

    /**
     * Log the user in (also satisfies the MFA challenge for the current session).
     */
    public function login(AssertedRequest $request): Response
    {
        $ok = $request->login();
        $user = auth()->user() ?: $request->user();
        if ($ok && $user) {
            $request->session()->put('mfa_verified_for', $user->id);
            $user->forceFill(['last_login_at' => now()])->save();
            \App\Models\AuditLog::record('passkey_login', $user);
        }

        return response()->noContent($ok ? 204 : 422);
    }
}

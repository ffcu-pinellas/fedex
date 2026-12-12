<?php

namespace App\Http\Controllers\WebAuthn;

use App\Services\MfaService;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use Laragear\WebAuthn\Http\Requests\AttestationRequest;
use Laragear\WebAuthn\Http\Requests\AttestedRequest;

use function response;

class WebAuthnRegisterController
{
    /**
     * Returns a challenge to be verified by the user device.
     */
    public function options(AttestationRequest $request): Responsable
    {
        return $request
            ->fastRegistration()
//            ->userless()
//            ->allowDuplicates()
            ->toCreate();
    }

    /**
     * Registers a device for further WebAuthn authentication.
     */
    public function register(AttestedRequest $request): Response
    {
        $request->save();

        $user = $request->user();
        if ($user) {
            app(MfaService::class)->markPasskeyEnrolled($user);
            \App\Models\AuditLog::record('passkey_registered', $user);
        }

        return response()->noContent();
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regression guard for the Live passkey failure
 * "Cannot read properties of undefined (reading 'filter')".
 *
 * Root cause: in webauthn.js #parseOutgoingCredentials, the object literal
 * ended without a semicolon and the next statement began with `[`, so JS
 * parsed it as computed member access on the object (undefined) and called
 * .filter on it — after navigator.credentials.create() succeeded. This is
 * present verbatim in the Laragear helper; the portal copy must keep the
 * semicolon (and its matching ?v= cache-bust on both including pages).
 */
class WebAuthnJsRegressionTest extends TestCase
{
    public function test_webauthn_js_has_no_asi_hazard_before_response_field_list(): void
    {
        $js = (string) file_get_contents(public_path('portal-assets/webauthn.js'));

        $this->assertStringNotContainsString(
            "response: {},\n        }\n\n        [",
            $js,
            'Missing semicolon reintroduces the member-access ASI hazard in #parseOutgoingCredentials.'
        );
        $this->assertStringContainsString(
            "response: {},\n        };\n\n        const responseData = credentials.response || {};",
            $js
        );
    }

    public function test_security_pages_load_the_fixed_webauthn_js_version(): void
    {
        foreach (['portal.security.index', 'portal.security.challenge'] as $view) {
            $html = (string) file_get_contents(
                resource_path('views/' . str_replace('.', '/', $view) . '.blade.php')
            );
            $this->assertStringContainsString('webauthn.js?v=20261215a', $html, "{$view} must bust the service-worker cache for the fixed helper.");
            $this->assertStringNotContainsString('webauthn.js?v=20261214b', $html);
        }
    }
}

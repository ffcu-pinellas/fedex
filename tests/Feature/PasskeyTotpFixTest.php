<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\MfaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Regression tests for two live bugs:
 * 1. Passkey registration failed because the WebAuthn Relying Party ID was
 *    "localhost" on the production host ("not a registrable domain suffix").
 * 2. The authenticator QR never rendered (BaconQrCode v2 API against v3),
 *    and the setup page regenerated the secret on every load, invalidating
 *    keys already entered into authenticator apps such as Duo.
 */
class PasskeyTotpFixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->delete();
        Setting::flushCache();
    }

    private function user(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true]);
    }

    public function test_register_options_use_current_request_host_as_rp_id(): void
    {
        $this->actingAs($this->user())
            ->post('http://portal.example.test/webauthn/register/options')
            ->assertOk()
            ->assertJsonPath('rp.id', 'portal.example.test');
    }

    public function test_login_options_use_current_request_host_as_rp_id(): void
    {
        $this->post('http://portal.example.test/webauthn/login/options')
            ->assertOk()
            ->assertJsonPath('rpId', 'portal.example.test');
    }

    public function test_totp_setup_renders_qr_svg_and_a_stable_grouped_secret(): void
    {
        $user = $this->user();

        $first = $this->actingAs($user)->get(route('portal.security.totp.setup'))->assertOk();
        $first->assertSee('<svg', false);
        $first->assertDontSee('QR code unavailable');

        $secret = (string) session('totp_pending_secret');
        $this->assertSame(32, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);
        $first->assertSee(implode(' ', str_split($secret, 4)));

        // Reloading setup must NOT rotate the secret (Duo keeps working).
        $second = $this->actingAs($user)->get(route('portal.security.totp.setup'))->assertOk();
        $this->assertSame($secret, (string) session('totp_pending_secret'));
        $second->assertSee(implode(' ', str_split($secret, 4)));
    }

    public function test_totp_enable_accepts_code_generated_from_the_displayed_secret(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('portal.security.totp.setup'))->assertOk();
        $secret = (string) session('totp_pending_secret');

        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->actingAs($user)
            ->post(route('portal.security.totp.enable'), ['code' => $code])
            ->assertRedirect(route('portal.security'));

        $user->refresh();
        $this->assertNotNull($user->two_factor_enabled_at);
        $this->assertContains('totp', $user->mfaMethods());
        $this->assertSame('', (string) session('totp_pending_secret'));
    }

    public function test_standard_rfc6238_code_verifies_like_any_authenticator_app(): void
    {
        $user = $this->user();
        $mfa = app(MfaService::class);
        $secret = $mfa->generateTotpSecret();

        // Independent RFC 6238 computation (what Duo/Google/Microsoft produce).
        $code = $this->independentTotp($secret);
        $user->forceFill(['two_factor_secret' => $secret])->save();

        $this->assertTrue($mfa->verifyTotp($user->fresh(), $code));
    }

    private function independentTotp(string $base32Secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper($base32Secret)) as $char) {
            $value = strpos($alphabet, $char);
            $this->assertNotFalse($value, "Secret char {$char} is not base32");
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            $key .= chr((int) bindec(str_pad($byte, 8, '0', STR_PAD_RIGHT)));
        }
        $counter = (int) floor(time() / 30);
        $hash = hash_hmac('sha1', pack('J', $counter), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }
}

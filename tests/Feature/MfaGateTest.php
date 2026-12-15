<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\MfaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FedEx-styled two-step verification gate (admin / staff / customers):
 * PIN, email OTP and passkey options enforced after password sign-in.
 */
class MfaGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Setting::query()->delete();
        Setting::flushCache();
    }

    private function user(string $role, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'is_active' => true,
            'password' => Hash::make('Secret12345'),
        ], $overrides));
    }

    private function enrolPin(User $user, string $pin = '4271'): User
    {
        app(MfaService::class)->setPin($user, $pin);
        return $user->refresh();
    }

    public function test_default_mode_is_required_all_and_covers_customers(): void
    {
        $mfa = app(MfaService::class);
        $this->assertSame('required_all', $mfa->mode());

        $customer = $this->user('user');
        $this->assertTrue($mfa->challengeRequired($customer));
        // Not enforced (and never locked out) until a method is enrolled.
        $this->assertFalse($mfa->challengeEnforced($customer));

        $customer->forceFill(['mfa_methods' => 'email'])->save();
        $this->assertTrue($mfa->challengeEnforced($customer->refresh()));
    }

    public function test_admin_is_gated_until_pin_is_verified(): void
    {
        Setting::setValue('mfa_mode', 'required_all', 'string', 'security');
        $admin = $this->enrolPin($this->user('admin'), '4271');

        $this->post(route('admin.login.post'), [
            'email' => $admin->email,
            'password' => 'Secret12345',
        ])->assertRedirect(route('portal.security.challenge'));

        // The admin area stays behind the gate.
        $this->get('/portal/admin/dashboard')
            ->assertRedirect(route('portal.security.challenge'));

        // Gate is the FedEx-styled tabbed page with PIN, email and keypad.
        $this->get(route('portal.security.challenge'))
            ->assertOk()
            ->assertSee('data-gate="mfa-gate"', false)
            ->assertSee('data-gate-tab="pin"', false)
            ->assertSee('data-gate-tab="email"', false)
            ->assertSee('Security PIN');

        // Wrong PIN: error, still gated.
        $this->post(route('portal.security.challenge.pin'), ['pin' => '0000'])
            ->assertSessionHasErrors('pin');
        $this->get('/portal/admin/dashboard')
            ->assertRedirect(route('portal.security.challenge'));

        // Correct PIN: through to the dashboard.
        $this->post(route('portal.security.challenge.pin'), ['pin' => '4271'])
            ->assertRedirect('/portal/admin/dashboard');
        $this->get('/portal/admin/dashboard')->assertOk();
    }

    public function test_officer_is_gated_in_staff_mode(): void
    {
        Setting::setValue('mfa_mode', 'staff', 'string', 'security');
        $officer = $this->enrolPin($this->user('officer'), '9182');

        $this->post('/staff/login', [
            'email' => $officer->email,
            'password' => 'Secret12345',
        ])->assertRedirect(route('portal.security.challenge'));

        $this->post(route('portal.security.challenge.pin'), ['pin' => '9182'])
            ->assertRedirect('/portal/officer/dashboard');
    }

    public function test_customer_email_otp_gate(): void
    {
        Setting::setValue('mfa_mode', 'required_all', 'string', 'security');
        $customer = $this->user('user', ['mfa_methods' => 'email']);
        $customer->forceFill([
            'otp_code' => hash('sha256', '123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->post('/secure-login', [
            'email' => $customer->email,
            'password' => 'Secret12345',
        ])->assertRedirect(route('portal.security.challenge'));

        $this->post(route('portal.security.challenge.otp'), ['code' => '000000'])
            ->assertSessionHasErrors('otp');

        $this->post(route('portal.security.challenge.otp'), ['code' => '123456'])
            ->assertRedirect('/portal/user/dashboard');

        $this->get('/portal/user/dashboard')->assertOk();
    }

    public function test_unenrolled_customer_is_not_locked_out(): void
    {
        Setting::setValue('mfa_mode', 'required_all', 'string', 'security');
        $customer = $this->user('user');

        $this->post('/secure-login', [
            'email' => $customer->email,
            'password' => 'Secret12345',
        ])->assertRedirect('/portal/user/dashboard');

        $this->get('/portal/user/dashboard')->assertOk();
    }

    public function test_gate_shows_biometric_button_when_passkey_enrolled(): void
    {
        $user = $this->enrolPin($this->user('user'), '4271');
        $user->forceFill(['mfa_methods' => 'pin,passkey'])->save();

        $this->actingAs($user)
            ->get(route('portal.security.challenge'))
            ->assertOk()
            ->assertSee('passkey-login-btn', false)
            ->assertSee('Sign in with Touch ID / Face ID / Windows Hello')
            ->assertSee('data-key="1"', false)
            ->assertSee('data-key="back"', false);
    }

    public function test_pin_lockout_after_five_failures(): void
    {
        $user = $this->enrolPin($this->user('admin'), '4271');

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)
                ->post(route('portal.security.challenge.pin'), ['pin' => '0000'])
                ->assertSessionHasErrors('pin');
        }

        $user->refresh();
        $this->assertTrue($user->isMfaLocked());

        // Even the correct PIN is refused while locked.
        $this->actingAs($user)
            ->post(route('portal.security.challenge.pin'), ['pin' => '4271'])
            ->assertSessionHasErrors('pin');
    }

    public function test_resend_otp_json_creates_a_code(): void
    {
        $user = $this->user('user');

        $this->actingAs($user)
            ->postJson(route('portal.security.challenge.otp.send'))
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $user->refresh();
        $this->assertNotEmpty($user->otp_code);
        $this->assertTrue($user->otp_expires_at->isFuture());
        $this->assertContains('email', $user->mfaMethods());
    }

    // ---------- Admin-managed PIN + enforcement overrides ----------

    public function test_admin_can_set_and_change_user_pin(): void
    {
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        $admin = $this->user('admin');
        $customer = $this->user('user');

        $this->actingAs($admin)
            ->post(route('admin.users.controls.pin', $customer), [
                'new_pin' => '4271',
                'new_pin_confirmation' => '4271',
            ])
            ->assertRedirect();

        $customer->refresh();
        $this->assertTrue(Hash::check('4271', $customer->pin_hash));
        $this->assertContains('pin', $customer->mfaMethods());

        $this->actingAs($admin)
            ->post(route('admin.users.controls.pin', $customer), [
                'new_pin' => '9182',
                'new_pin_confirmation' => '9182',
            ])
            ->assertRedirect();
        $customer->refresh();
        $this->assertTrue(Hash::check('9182', $customer->pin_hash));
        $this->assertFalse(Hash::check('4271', $customer->pin_hash));

        // Mismatched confirmation is rejected.
        $this->actingAs($admin)
            ->post(route('admin.users.controls.pin', $customer), [
                'new_pin' => '1111',
                'new_pin_confirmation' => '2222',
            ])
            ->assertSessionHasErrors('new_pin_confirmation');
    }

    public function test_admin_mfa_override_required_exempt_and_suspend(): void
    {
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        $admin = $this->user('admin');
        $customer = $this->user('user');
        $mfa = app(MfaService::class);

        // Always require: enforced even with no enrolled method (email gate is the fallback).
        $this->actingAs($admin)->post(route('admin.users.controls.mfa-override', $customer), [
            'mfa_enforcement' => 'required',
            'suspend_hours' => 0,
        ])->assertRedirect();
        $customer->refresh();
        $this->assertSame('required', $customer->mfa_enforcement);
        $this->assertTrue($mfa->challengeRequired($customer));
        $this->assertTrue($mfa->challengeEnforced($customer));

        // Exempt: never challenged, even in strict global mode.
        $this->actingAs($admin)->post(route('admin.users.controls.mfa-override', $customer), [
            'mfa_enforcement' => 'exempt',
            'suspend_hours' => 0,
        ])->assertRedirect();
        $customer->refresh();
        Setting::setValue('mfa_mode', 'required_all', 'string', 'security');
        Setting::flushCache();
        $this->assertFalse($mfa->challengeRequired($customer));

        // Temporary suspension beats the global policy, then expires.
        $this->actingAs($admin)->post(route('admin.users.controls.mfa-override', $customer), [
            'mfa_enforcement' => 'inherit',
            'suspend_hours' => 24,
        ])->assertRedirect();
        $customer->refresh();
        $this->assertNull($customer->mfa_enforcement);
        $this->assertTrue($customer->isMfaSuspended());
        $this->assertFalse($mfa->challengeEnforced($customer));

        $this->travel(25)->hours();
        $customer->refresh();
        $this->assertFalse($customer->isMfaSuspended());
        $this->travelBack();

        // Resume clears a suspension immediately (even one set in the future).
        $mfa->suspendUser($customer, 48);
        $this->actingAs($admin)->post(route('admin.users.controls.mfa-resume', $customer))->assertRedirect();
        $this->assertNull($customer->refresh()->mfa_suspended_until);
    }

    public function test_required_override_gates_customer_even_when_global_mode_off(): void
    {
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        $customer = $this->user('user');
        app(MfaService::class)->setEnforcement($customer, 'required');

        $this->post('/secure-login', [
            'email' => $customer->email,
            'password' => 'Secret12345',
        ])->assertRedirect(route('portal.security.challenge'));
    }

    public function test_global_suspension_turns_gate_off_and_resume_turns_it_back_on(): void
    {
        Setting::setValue('mfa_mode', 'required_all', 'string', 'security');
        $customer = $this->enrolPin($this->user('user'), '4271');
        $mfa = app(MfaService::class);
        $this->assertTrue($mfa->challengeEnforced($customer));

        $mfa->suspendGlobally(24);
        $this->assertTrue($mfa->globallySuspended());
        $this->assertFalse($mfa->challengeEnforced($customer));

        $this->post('/secure-login', [
            'email' => $customer->email,
            'password' => 'Secret12345',
        ])->assertRedirect('/portal/user/dashboard');
        $this->post(route('portal.logout'));

        $mfa->resumeGlobally();
        $this->assertFalse($mfa->globallySuspended());
        $this->assertTrue($mfa->challengeEnforced($customer->refresh()));

        // Expiry also resumes automatically.
        $mfa->suspendGlobally(1);
        $this->travel(2)->hours();
        $this->assertFalse($mfa->globallySuspended());
        $this->travelBack();
    }

    public function test_settings_global_suspend_endpoints(): void
    {
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        $super = $this->user('super_admin');

        $this->actingAs($super)
            ->post(route('admin.settings.mfa.global-suspend'), ['hours' => 24])
            ->assertRedirect();
        $this->assertNotEmpty(Setting::getValue('mfa_suspended_until', ''));

        $this->actingAs($super)
            ->post(route('admin.settings.mfa.global-resume'))
            ->assertRedirect();
        $this->assertSame('', (string) Setting::getValue('mfa_suspended_until', ''));
    }
}

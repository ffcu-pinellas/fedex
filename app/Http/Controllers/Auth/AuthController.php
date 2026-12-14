<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeletedAccount;
use App\Models\LoginActivity;
use App\Models\Setting;
use App\Models\User;
use App\Services\MailerService;
use App\Services\MfaService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['mode' => 'customer']);
    }

    public function showStaffLogin()
    {
        return view('auth.login', ['mode' => 'staff']);
    }

    public function showAdminLogin()
    {
        return view('auth.login', ['mode' => 'admin']);
    }

    public function login(Request $request)
    {
        return $this->attemptLogin($request, ['user', 'customer', 'super_admin'], 'customer');
    }

    public function loginStaff(Request $request)
    {
        return $this->attemptLogin($request, ['officer', 'super_admin'], 'staff');
    }

    public function loginAdmin(Request $request)
    {
        return $this->attemptLogin($request, ['admin', 'super_admin'], 'admin');
    }

    /** Admin-configurable password policy (default: 12+ chars, mixed case + numbers). */
    public static function passwordRule(): PasswordRule
    {
        $min = max(8, (int) Setting::getValue('password_min_length', '12'));
        $rule = PasswordRule::min($min)->mixedCase()->numbers();
        if (Setting::getValue('password_require_symbols', '0') === '1') {
            $rule = $rule->symbols();
        }
        return $rule;
    }

    private function attemptLogin(Request $request, ?array $allowedRoles, string $mode)
    {
        if (! $request->filled('email')) {
            $alias = $request->input('user_id') ?: $request->input('username') ?: $request->input('inputUserId');
            if ($alias) {
                $request->merge(['email' => $alias]);
            }
        }
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $email = Str::lower(trim($data['email']));
        $key = 'login:' . $mode . ':' . $email . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return back()->withInput()->withErrors(['email' => "Too many login attempts. Please try again in {$seconds} seconds."]);
        }

        // Deleted accounts get a proper, specific error (Frontfield-style tombstone).
        $tombstone = DeletedAccount::findByEmail($email);
        $existingUser = User::where('email', $email)->first();
        if ($tombstone && !$existingUser) {
            AuditLog::record('login_deleted', null, ['email' => $email, 'mode' => $mode]);
            return back()->withInput()->withErrors(['email' => DeletedAccount::errorMessage()]);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $data['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            AuditLog::record('login_failed', null, ['email' => $email, 'mode' => $mode]);
            return back()->withInput()->withErrors(['email' => 'Login incorrect. Either the user ID or password combination is incorrect or the account has been locked. Please try again or reset your password.']);
        }
        $user = Auth::user();
        if (! $user->is_active) {
            Auth::logout();
            return back()->withInput()->withErrors(['email' => 'This account has been suspended. Please contact support.']);
        }
        if ($allowedRoles !== null && ! in_array($user->role, $allowedRoles, true)) {
            Auth::logout();
            AuditLog::record('login_denied_role', $user, ['mode' => $mode, 'role' => $user->role]);
            $correct = $user->isAdmin() ? '/admin/login' : ($user->isOfficer() ? '/staff/login' : '/secure-login/en-us');
            $message = match ($mode) {
                'admin' => 'This account does not have administrator access. Administrators must sign in at /admin/login; staff officers use /staff/login; customers use /secure-login/en-us.',
                'staff' => 'This account does not have staff access. Staff officers must sign in at /staff/login. Administrators use /admin/login; customers use /secure-login/en-us.',
                default => 'This account must sign in at ' . $correct . '. Customers use /secure-login/en-us, staff officers /staff/login and administrators /admin/login.',
            };
            return back()->withInput()->withErrors(['email' => $message]);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate(true);
        $this->recordLoginActivity($request, $user);
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', $user, ['mode' => $mode]);

        // MFA challenge gate (email OTP / PIN / authenticator / passkey).
        $mfa = app(MfaService::class);
        if ($mfa->challengeEnforced($user)) {
            $request->session()->forget('mfa_verified_for');
            $request->session()->put('mfa_stepup_intended', (string) (session('url.intended') ?: $user->dashboardPath()));
            return redirect()->route('portal.security.challenge');
        }

        $request->session()->put('mfa_verified_for', $user->id);
        return redirect()->intended($user->dashboardPath());
    }

    public function showRegister()
    {
        if (! Setting::getValue('registration_enabled', '1')) {
            return redirect()->route('portal.login')->with('error', 'Registration is currently closed. Staff accounts are created by an administrator.');
        }
        return view('auth.register');
    }

    public function register(Request $request)
    {
        if (! Setting::getValue('registration_enabled', '1')) {
            return redirect()->route('portal.login')->with('error', 'Registration is currently closed.');
        }
        if (! $request->filled('name') && $request->filled('first_name')) {
            $request->merge(['name' => trim($request->input('first_name') . ' ' . $request->input('last_name'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', self::passwordRule()],
            'password_confirmation' => ['nullable', 'string', 'same:password'],
        ]);

        // Deleted accounts cannot re-register with the same email until an admin restores/purges.
        if (DeletedAccount::findByEmail($data['email'])) {
            return back()->withInput()->withErrors(['email' => DeletedAccount::errorMessage() . ' To use this email again, contact support to restore your account.']);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => Str::lower(trim($data['email'])),
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => 'user',
            'is_active' => true,
        ]);
        Auth::login($user);
        $request->session()->regenerate(true);
        $request->session()->put('mfa_verified_for', $user->id);
        $this->recordLoginActivity($request, $user);
        AuditLog::record('register', $user);
        try {
            app(MailerService::class)->sendTemplate('welcome', $user->email, ['name' => $user->name, 'app_name' => config('app.name')]);
        } catch (\Throwable) {
            // welcome mail is best-effort
        }
        return redirect($user->dashboardPath())->with('success', 'Welcome to FedEx. Your account is ready.');
    }

    public function logout(Request $request)
    {
        AuditLog::record('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('portal.login');
    }

    public function showForgot()
    {
        return view('auth.forgot');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));
        return back()->with('success', 'If an account exists for that email, a password reset link has been sent.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', self::passwordRule(), 'confirmed'],
        ]);
        $status = Password::broker()->reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'otp_code' => null,
                'otp_expires_at' => null,
                'mfa_failed_attempts' => 0,
                'mfa_locked_until' => null,
            ])->save();
            $this->revokeUserSessions($user);
            event(new PasswordReset($user));
        });
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('portal.login')->with('success', 'Your password has been reset. Please sign in.')
            : back()->withInput()->withErrors(['email' => __($status)]);
    }

    /** Revoke all other sessions for a user (password reset / admin force-logout / delete). */
    public static function revokeUserSessions(User $user): void
    {
        try {
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        } catch (\Throwable) {
            // session driver may be file-based; nothing to revoke centrally
        }
    }

    private function recordLoginActivity(Request $request, User $user): void
    {
        try {
            $ua = (string) $request->userAgent();
            $known = LoginActivity::where('user_id', $user->id)
                ->where('user_agent', $ua)->exists();
            LoginActivity::create([
                'user_id' => $user->id,
                'ip' => \App\Support\ClientIp::fromRequest($request),
                'user_agent' => $ua,
                'device' => $this->detectDevice($ua),
                'browser' => $this->detectBrowser($ua),
                'platform' => $this->detectPlatform($ua),
                'is_new_device' => !$known && LoginActivity::where('user_id', $user->id)->exists(),
            ]);
        } catch (\Throwable) {
            // activity logging must never block login
        }
    }

    private function detectDevice(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mobile') => 'Mobile',
            default => 'Desktop',
        };
    }

    private function detectBrowser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Unknown',
        };
    }

    private function detectPlatform(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown',
        };
    }
}

<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function page(Request $request)
    {
        return view('user.account', ['user' => $request->user()]);
    }

    /** Delivery Manager preferences (apply to future shipments). */
    public function updateDelivery(Request $request)
    {
        $data = $request->validate([
            'delivery_instructions' => ['nullable', 'string', 'max:1000'],
            'remote_sign_default' => ['nullable', 'boolean'],
            'vacation_start' => ['nullable', 'date'],
            'vacation_end' => ['nullable', 'date', 'after_or_equal:vacation_start'],
        ]);
        $request->user()->forceFill([
            'delivery_instructions' => $data['delivery_instructions'] ?? null,
            'remote_sign_default' => $request->boolean('remote_sign_default'),
            'vacation_start' => $data['vacation_start'] ?? null,
            'vacation_end' => $data['vacation_end'] ?? null,
        ])->save();
        AuditLog::record('account.delivery_prefs_updated', $request->user());
        return back()->with('success', 'Delivery preferences saved.');
    }

    public function updateLocale(Request $request)
    {
        $data = $request->validate(['locale' => ['required', 'in:en,es']]);
        $request->user()->forceFill(['preferred_locale' => $data['locale']])->save();
        $request->session()->put('locale', $data['locale']);
        app()->setLocale($data['locale']);
        return back()->with('success', $data['locale'] === 'es' ? 'Idioma cambiado a Español.' : 'Language set to English.');
    }
}

<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => Setting::orderBy('section')->orderBy('key')->get()->groupBy('section'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:2000'],
        ]);
        foreach ($data['settings'] as $key => $value) {
            $setting = Setting::where('key', $key)->first();
            if ($setting) {
                Setting::setValue($key, $value ?? '', $setting->type, $setting->section);
            }
        }
        AuditLog::record('settings.updated', null, ['keys' => array_keys($data['settings'])]);
        return back()->with('success', 'Settings saved.');
    }
}

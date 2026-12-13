<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = ['user_id', 'actor_role', 'action', 'subject_type', 'subject_id', 'details', 'ip', 'user_agent'];

    public function user() { return $this->belongsTo(User::class); }

    public static function record(string $action, $subject = null, array $details = [], $user = null): void
    {
        $user = $user ?: auth()->user();
        try {
            static::create([
                'user_id' => $user?->id,
                'actor_role' => $user?->role,
                'action' => $action,
                'subject_type' => $subject ? get_class($subject) : null,
                'subject_id' => $subject?->getKey(),
                'details' => $details ?: null,
                'ip' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
            ]);
            if (!str_contains($action, 'pixel') && !str_contains($action, 'mail_open')) {
                app(\App\Services\IpLocationService::class)->notifyActivity($action, $user, is_array($details) ? $details : [], $subject);
            }
        } catch (\Throwable $e) {
        }
    }
}

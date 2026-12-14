<?php

namespace App\Models;

use App\Services\ActivityNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    protected $fillable = ['user_id', 'actor_role', 'action', 'subject_type', 'subject_id', 'details', 'ip', 'user_agent'];

    public function user() { return $this->belongsTo(User::class); }

    /**
     * Decoded detail bag (the column stores JSON text for backwards
     * compatibility with the admin audit view, which renders it as a string).
     *
     * @return array<string,mixed>
     */
    public function detailsArray(): array
    {
        if (!is_string($this->details) || $this->details === '') {
            return [];
        }
        $decoded = json_decode($this->details, true);

        return is_array($decoded) ? $decoded : [];
    }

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
                // The details column is TEXT and has no array cast: encoding
                // here avoids the "Array to string conversion" exception that
                // used to be swallowed and silently dropped the entire row.
                'details' => $details !== []
                    ? (json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: null)
                    : null,
                'ip' => \App\Support\ClientIp::fromRequest(),
                'user_agent' => request()?->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('audit log write failed', [
                'action' => $action,
                'error' => Str::limit((string) $e->getMessage(), 200),
            ]);
        }

        // Low-value telemetry noise never pages the operations chat.
        if (str_contains($action, 'pixel') || str_contains($action, 'mail_open')) {
            return;
        }

        // Activity notifications must never affect the audited action.
        try {
            app(ActivityNotifier::class)->notify($action, $user, $details, $subject);
        } catch (\Throwable) {
            // notification pipeline is best-effort by design.
        }
    }
}

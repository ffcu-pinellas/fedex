<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class DeletedAccount extends Model
{
    protected $fillable = ['email', 'email_hash', 'name', 'reason', 'deleted_by', 'deleted_at'];

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }

    public static function hashEmail(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public static function findByEmail(string $email): ?self
    {
        return static::query()->where('email', mb_strtolower(trim($email)))
            ->orWhere('email_hash', static::hashEmail($email))->first();
    }

    public static function record(string $email, ?string $name, ?string $reason, ?int $deletedBy): void
    {
        static::updateOrCreate(
            ['email' => mb_strtolower(trim($email))],
            ['email_hash' => static::hashEmail($email), 'name' => $name, 'reason' => $reason, 'deleted_by' => $deletedBy, 'deleted_at' => now()]
        );
    }

    public function deleter() { return $this->belongsTo(User::class, 'deleted_by'); }

    /** Proper deleted-account error shown at login/registration (no account data leaked). */
    public static function errorMessage(): string
    {
        return 'This account has been deleted and can no longer be used. If you believe this is a mistake, contact support.';
    }

    public function restoreAccount(string $temporaryPassword): User
    {
        $user = User::create([
            'name' => $this->name ?: 'Restored User',
            'email' => $this->email,
            'password' => Hash::make($temporaryPassword),
            'role' => 'user',
            'is_active' => true,
        ]);
        $this->delete();
        return $user;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserNotification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'user_id', 'type', 'title', 'body', 'shipment_id', 'tracking_number', 'data', 'read_at',
    ];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function isRead(): bool { return $this->read_at !== null; }
}

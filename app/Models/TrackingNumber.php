<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrackingNumber extends Model
{
    public const STATUSES = ['available', 'assigned', 'used', 'invalid', 'void'];

    protected $fillable = [
        'number', 'format', 'service_code', 'status', 'shipment_id',
        'generated_by', 'invalid_reason', 'invalidated_by', 'invalidated_at',
    ];

    protected function casts(): array
    {
        return ['invalidated_at' => 'datetime'];
    }

    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function generator() { return $this->belongsTo(User::class, 'generated_by'); }
    public function invalidator() { return $this->belongsTo(User::class, 'invalidated_by'); }

    public function isUsable(): bool
    {
        return in_array($this->status, ['available', 'assigned'], true);
    }
}

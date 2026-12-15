<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    protected $fillable = [
        'user_id', 'label', 'kind', 'company', 'contact_name', 'email', 'phone',
        'address_line1', 'address_line2', 'city', 'state', 'postal', 'country', 'is_default',
        'validation_status', 'validation_details', 'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'validation_details' => 'array',
            'validated_at' => 'datetime',
        ];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function summary(): string
    {
        return trim(($this->contact_name ?? '') . ' — ' . trim(($this->address_line1 ?? '') . ' ' . ($this->city ?? '') . ' ' . ($this->state ?? '') . ' ' . ($this->postal ?? '')));
    }

    /** @return array<string,mixed> shipment field payload for sender/recipient prefix */
    public function toShipmentFields(string $prefix): array
    {
        return [
            $prefix . '_name' => $this->company ?: $this->contact_name,
            $prefix . '_address' => trim(($this->address_line1 ?? '') . ($this->address_line2 ? ', ' . $this->address_line2 : '')) ?: null,
            $prefix . '_city' => $this->city,
            $prefix . '_state' => $this->state,
            $prefix . '_postal' => $this->postal,
            $prefix . '_country' => $this->country ?: 'US',
            $prefix . '_phone' => $this->phone,
            $prefix . '_email' => $this->email,
        ];
    }
}

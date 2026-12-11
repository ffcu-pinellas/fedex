<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    public const TYPES = ['hub', 'station', 'branch', 'office', 'dropoff'];

    protected $fillable = [
        'code', 'name', 'type', 'address', 'city', 'state', 'postal_code', 'country',
        'phone', 'email', 'latitude', 'longitude', 'hours', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }

    public function displayAddress(): string
    {
        return trim(implode(', ', array_filter([$this->city, $this->state, $this->postal_code, $this->country])));
    }
}

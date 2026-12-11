<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $table = 'services';

    protected $fillable = [
        'code', 'name', 'description', 'base_rate', 'per_kg_rate',
        'estimated_days', 'tracking_format', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'base_rate' => 'decimal:2',
            'per_kg_rate' => 'decimal:2',
            'estimated_days' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }
}

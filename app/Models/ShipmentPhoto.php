<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * C11 — optional package photo metadata (files live on the private `local`
 * disk; only the relative path and file facts are stored).
 */
class ShipmentPhoto extends Model
{
    protected $fillable = ['shipment_id', 'path', 'original_name', 'mime', 'size'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }
}

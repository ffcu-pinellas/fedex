<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One file on the database-backed "local" disk (see
 * App\Support\DatabaseFilesystemAdapter). Contents are the raw file
 * bytes; the owning records (shipments, tracking events, documents…)
 * keep referencing files by path exactly as before.
 */
class StoredFile extends Model
{
    protected $fillable = [
        'path',
        'contents',
        'mime_type',
    ];

    protected $hidden = [
        'contents',
    ];

    protected function casts(): array
    {
        return [
            'contents' => 'string',
        ];
    }
}

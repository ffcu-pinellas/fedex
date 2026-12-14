<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per backup archive written to storage/app/backups.
 * Backs the "last backup" status cards and the missed-backup warning.
 */
class BackupRun extends Model
{
    protected $fillable = [
        'filename', 'size', 'encrypted', 'customers_count', 'shipments_count',
        'tables_count', 'source', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'encrypted' => 'boolean',
            'customers_count' => 'integer',
            'shipments_count' => 'integer',
            'tables_count' => 'integer',
        ];
    }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function humanSize(): string
    {
        $bytes = max(0, (int) $this->size);
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return number_format($bytes) . ' bytes';
    }
}

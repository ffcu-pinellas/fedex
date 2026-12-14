<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimAttachment extends Model
{
    protected $fillable = ['claim_id', 'user_id', 'path', 'original_name', 'mime', 'size', 'kind'];

    protected $casts = ['size' => 'integer'];

    public const KINDS = ['photo' => 'Photo', 'invoice' => 'Invoice', 'receipt' => 'Receipt'];

    public function claim()
    {
        return $this->belongsTo(Claim::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/')
            || in_array(strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf'
            || strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION)) === 'pdf';
    }

    public function kindLabel(): string
    {
        return __('claims.kinds.' . ($this->kind ?: 'photo'));
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0) . ' KB';
        }

        return $bytes . ' B';
    }
}

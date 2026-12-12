<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    public const STATUSES = ['requested', 'submitted', 'approved', 'rejected'];

    protected $fillable = [
        'user_id', 'shipment_id', 'uploaded_by', 'category', 'title', 'path',
        'status', 'visibility', 'review_note', 'reviewed_by',
    ];

    public function user() { return $this->belongsTo(User::class); }
    public function shipment() { return $this->belongsTo(Shipment::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function isVisibleTo(User $user): bool
    {
        return $this->visibility === 'client' || $user->isStaff();
    }
}

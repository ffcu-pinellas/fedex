<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Claim extends Model {
    protected $fillable = ['user_id','shipment_id','tracking_number','type','subject','description','amount','status','admin_notes','resolution','decided_by','decided_at'];
    protected $casts = ['amount'=>'decimal:2','decided_at'=>'datetime'];
    public const STATUSES = ['open','in_review','approved','rejected','paid','closed'];
    public const TYPES = ['delay'=>'Delayed delivery','damage'=>'Damaged package','loss'=>'Lost package','missing'=>'Missing item','other'=>'Other'];
    public function user(){ return $this->belongsTo(User::class); }
    public function shipment(){ return $this->belongsTo(Shipment::class); }
    public function messages(){ return $this->hasMany(ClaimMessage::class)->oldest(); }
    public function statusLabel(){ return ucwords(str_replace('_',' ',$this->status)); }

    /** FedEx badge colour for the current status. */
    public function statusColor(): string
    {
        return match ($this->status) {
            'approved', 'paid' => 'green',
            'rejected' => 'red',
            'in_review' => 'amber',
            'closed' => 'grey',
            default => 'blue',
        };
    }}

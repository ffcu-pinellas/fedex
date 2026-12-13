<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StaffPayoutRequest extends Model {
    protected $fillable = ['user_id','amount','period_start','period_end','status','reviewed_by','notes'];
    protected $casts = ['amount'=>'decimal:2','period_start'=>'date','period_end'=>'date'];
    public function user(){ return $this->belongsTo(User::class); }
}

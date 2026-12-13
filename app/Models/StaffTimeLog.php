<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StaffTimeLog extends Model {
    protected $fillable = ['user_id','clock_in','clock_out','break_start','break_end','break_minutes','status','notes','ip_in','ip_out'];
    protected $casts = ['clock_in'=>'datetime','clock_out'=>'datetime','break_start'=>'datetime','break_end'=>'datetime'];
    public function user(){ return $this->belongsTo(User::class); }
    public function workedMinutes(): int {
        $end = $this->clock_out ?? now();
        return max(0, (int) $this->clock_in->diffInMinutes($end) - (int) $this->break_minutes);
    }
}

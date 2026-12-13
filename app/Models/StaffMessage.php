<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StaffMessage extends Model {
    protected $fillable = ['sender_id','recipient_id','body','file_path','file_name','read_at'];
    protected $casts = ['read_at'=>'datetime'];
    public function sender(){ return $this->belongsTo(User::class,'sender_id'); }
    public function recipient(){ return $this->belongsTo(User::class,'recipient_id'); }
}

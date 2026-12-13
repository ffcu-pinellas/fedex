<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StaffTask extends Model {
    protected $fillable = ['user_id','created_by','title','description','status','due_at','completed_at'];
    protected $casts = ['due_at'=>'datetime','completed_at'=>'datetime'];
    public function user(){ return $this->belongsTo(User::class); }
    public function creator(){ return $this->belongsTo(User::class,'created_by'); }
}

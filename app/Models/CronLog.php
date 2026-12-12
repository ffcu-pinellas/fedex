<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CronLog extends Model
{
    protected $fillable = ['job_name', 'status', 'output', 'duration_ms'];
}

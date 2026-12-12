<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    protected $fillable = ['template_code', 'recipient', 'subject', 'status', 'error', 'token', 'opened_at'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime'];
    }

    public function pixelUrl(): string
    {
        return url('/t/o/' . $this->token);
    }
}

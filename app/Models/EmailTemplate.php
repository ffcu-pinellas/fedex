<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = ['code', 'name', 'subject', 'body_html', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Render subject/body replacing {{key}} placeholders. */
    public function render(array $vars): array
    {
        $subject = $this->subject;
        $body = $this->body_html;
        foreach ($vars as $k => $v) {
            $subject = str_replace('{{' . $k . '}}', (string) $v, $subject);
            $body = str_replace('{{' . $k . '}}', e((string) $v), $body);
        }
        return [$subject, $body];
    }
}

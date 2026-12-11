<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'type', 'section'];

    public static function getValue(string $key, $default = null)
    {
        $all = Cache::rememberForever('settings.all', fn () => static::pluck('value', 'key')->all());
        return $all[$key] ?? $default;
    }

    public static function setValue(string $key, $value, string $type = 'string', string $section = 'general'): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => $type, 'section' => $section]
        );
        Cache::forget('settings.all');
    }

    public static function flushCache(): void
    {
        Cache::forget('settings.all');
    }

    public function boolValue(): bool
    {
        return in_array((string) $this->value, ['1', 'true', 'yes', 'on'], true);
    }
}

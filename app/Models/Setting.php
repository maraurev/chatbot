<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'encrypted'];

    protected $casts = ['encrypted' => 'boolean'];

    /** Claves que se guardan cifradas en la base de datos. */
    public const SECRET_KEYS = ['ai_api_key', 'wa_access_token', 'wa_app_secret'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('settings.all', function () {
            return static::all()->mapWithKeys(function (Setting $s) {
                $value = $s->value;
                if ($s->encrypted && $value !== null && $value !== '') {
                    try {
                        $value = Crypt::decryptString($value);
                    } catch (\Throwable) {
                        $value = null;
                    }
                }
                return [$s->key => $value];
            })->all();
        });

        $value = $all[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $encrypted = in_array($key, self::SECRET_KEYS, true);
        $stored = $value;
        if ($encrypted && $value !== null && $value !== '') {
            $stored = Crypt::encryptString((string) $value);
        }

        static::updateOrCreate(['key' => $key], ['value' => $stored, 'encrypted' => $encrypted]);
        Cache::forget('settings.all');
    }

    public static function setMany(array $values): void
    {
        foreach ($values as $k => $v) {
            static::set($k, $v);
        }
    }
}

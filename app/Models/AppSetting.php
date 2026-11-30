<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    /**
     * Jalur file dari kolom unggahan Filament: bisa string polos, JSON {"path": "path"}, atau "[]" saat dikosongkan.
     * Mengembalikan null kalau kosong, supaya tidak ada URL seperti /storage/[].
     */
    public static function filePath(mixed $value): ?string
    {
        if (is_string($value) && (str_starts_with(trim($value), '[') || str_starts_with(trim($value), '{'))) {
            $value = json_decode($value, true);
        }

        if (is_array($value)) {
            $first = reset($value);
            $value = $value === [] ? null : (is_string($first) && (str_contains($first, '/') || str_contains($first, '.')) ? $first : (string) array_key_first($value));
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected $fillable = [
        'app_name',
        'app_logo',
        'app_favicon',
        'locale',
        'plans_config',
    ];

    protected function casts(): array
    {
        return ['plans_config' => 'array'];
    }
}

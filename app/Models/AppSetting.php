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
        if (is_array($value)) {
            $value = $value === [] ? null : (string) (array_key_first($value) ?: reset($value));
        } elseif (is_string($value) && (str_starts_with(trim($value), '[') || str_starts_with(trim($value), '{'))) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) && $decoded !== [] ? (string) (is_string(array_key_first($decoded)) ? array_key_first($decoded) : reset($decoded)) : null;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    protected $fillable = [
        'app_name',
        'app_logo',
        'app_favicon',
        'locale',
    ];
}

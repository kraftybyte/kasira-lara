<?php

namespace App\Models;

use App\Services\Plan;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'status',
        'timezone',
        'currency',
        'is_active',
        'plan',
        'plan_expires_at',
        'plan_trial',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'slug' => 'string',
            'name' => 'string',
            'email' => 'string',
            'phone' => 'string',
            'status' => 'string',
            'timezone' => 'string',
            'currency' => 'string',
            'is_active' => 'boolean',
            'plan_expires_at' => 'datetime',
            'plan_trial' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'display_order' => 'integer',
        ];
    }

    /**
     * Slug dibuat sekali dari nama; tidak pernah diubah lagi karena dicetak di QR meja.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $tenant) {
            if (empty($tenant->slug) && ! empty($tenant->name)) {
                $tenant->slug = Str::slug($tenant->name);
            }

            // Tenant baru mulai dengan masa coba Pro; habis masa coba otomatis jadi Gratis (lihat App\Services\Plan)
            if (empty($tenant->plan)) {
                $tenant->plan = 'pro';
                $tenant->plan_trial = true;
                $tenant->plan_expires_at = now()->addDays(Plan::trialDays());
            }
        });
    }

    /**
     * Get the route key name for route model binding.
     * Uses slug instead of ID for security.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Get the route key (slug) for URLs.
     */
    public function getRouteKey(): string
    {
        return $this->slug;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'tenant_user'
        )->withPivot('status')
            ->withTimestamps();
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function receiptSetting(): HasOne
    {
        return $this->hasOne(TenantReceiptSetting::class);
    }

    /**
     * Find a tenant by slug with case-insensitive matching.
     * This ensures consistent behavior regardless of MySQL collation settings.
     *
     * @param  string  $slug  The slug to search for
     */
    /**
     * Waktu sekarang di zona waktu tenant; "hari ini" untuk laporan dan dapur mengikuti ini.
     */
    public function now(): CarbonInterface
    {
        return now($this->timezone ?: config('app.timezone'));
    }

    public function dayStart(string $date): Carbon
    {
        return Carbon::parse($date, $this->timezone ?: config('app.timezone'))->startOfDay()->setTimezone(config('app.timezone'));
    }

    public function dayEnd(string $date): Carbon
    {
        return Carbon::parse($date, $this->timezone ?: config('app.timezone'))->endOfDay()->setTimezone(config('app.timezone'));
    }

    public function timezoneLabel(): string
    {
        return match ($this->timezone) {
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => 'WIB',
        };
    }

    public static function findBySlug(string $slug): ?static
    {
        return static::whereRaw('LOWER(slug) = ?', [strtolower($slug)])->first();
    }

    /**
     * Find a tenant by slug or ID (fallback).
     * Useful when the route parameter might be either.
     */
    public static function findBySlugOrId(string|int $slugOrId): ?static
    {
        // Try exact slug match first
        $tenant = static::whereRaw('LOWER(slug) = ?', [strtolower((string) $slugOrId)])->first();

        // If not found and it's numeric, try ID lookup
        if (! $tenant && is_numeric($slugOrId)) {
            $tenant = static::find($slugOrId);
        }

        return $tenant;
    }
}

<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Product;
use App\Models\Table;
use App\Models\Tenant;

/**
 * Paket langganan tenant. Definisi (harga, batas, fitur) ada di config/plans.php;
 * status tenant di kolom tenants.plan, plan_expires_at, plan_trial.
 * Paket yang kedaluwarsa dihitung sebagai Gratis: fitur dikunci, data tidak pernah dihapus.
 */
final class Plan
{
    public const FREE = 'gratis';

    /**
     * Bawaan dari config/plans.php ditimpa nilai yang disimpan lewat menu Paket & Harga (app_settings.plans_config).
     *
     * @return array{trial_days: int, contact_whatsapp: string, plans: array<string, array<string, mixed>>, feature_labels: array<string, string>}
     */
    public static function settings(): array
    {
        return once(function (): array {
            $defaults = config('plans');
            $override = AppSetting::query()->first()?->plans_config ?? [];
            $plans = [];

            foreach ($defaults['plans'] as $key => $plan) {
                $plans[$key] = array_merge($plan, $override['plans'][$key] ?? []);
                $plans[$key]['limits'] = array_merge($plan['limits'], $override['plans'][$key]['limits'] ?? []);
            }

            return [
                'trial_days' => (int) ($override['trial_days'] ?? $defaults['trial_days']),
                'contact_whatsapp' => (string) (($override['contact_whatsapp'] ?? null) ?: $defaults['contact_whatsapp']),
                'plans' => $plans,
                'feature_labels' => $defaults['feature_labels'],
            ];
        });
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return self::settings()['plans'];
    }

    public static function trialDays(): int
    {
        return self::settings()['trial_days'];
    }

    /**
     * Kunci paket yang berlaku sekarang (kedaluwarsa atau tidak dikenal = Gratis).
     */
    public static function key(Tenant $tenant): string
    {
        $plan = (string) ($tenant->plan ?: self::FREE);

        if (! isset(self::all()[$plan]) || ($tenant->plan_expires_at && $tenant->plan_expires_at->isPast())) {
            return self::FREE;
        }

        return $plan;
    }

    public static function name(Tenant $tenant): string
    {
        return (string) (self::all()[self::key($tenant)]['name'] ?? ucfirst(self::key($tenant)));
    }

    public static function allows(?Tenant $tenant, string $feature): bool
    {
        if (! $tenant) {
            return false;
        }

        return in_array($feature, self::all()[self::key($tenant)]['features'] ?? [], true);
    }

    public static function limit(Tenant $tenant, string $key): ?int
    {
        $limit = self::all()[self::key($tenant)]['limits'][$key] ?? null;

        return $limit === null ? null : (int) $limit;
    }

    /**
     * Pesan penolakan kalau batas paket sudah tercapai, null kalau masih boleh menambah.
     */
    public static function limitExceeded(?Tenant $tenant, string $key): ?string
    {
        if (! $tenant) {
            return null;
        }

        $limit = self::limit($tenant, $key);

        if ($limit === null || (self::usage($tenant)[$key] ?? 0) < $limit) {
            return null;
        }

        $label = ['products' => 'produk', 'tables' => 'meja', 'users' => 'pengguna'][$key] ?? $key;

        return 'Paket '.self::name($tenant)." maksimal {$limit} {$label}. Upgrade paket di menu Langganan.";
    }

    /**
     * @return array{products: int, tables: int, users: int}
     */
    public static function usage(Tenant $tenant): array
    {
        return [
            'products' => Product::where('tenant_id', $tenant->id)->count(),
            'tables' => Table::where('tenant_id', $tenant->id)->count(),
            'users' => $tenant->users()->wherePivot('status', 'active')->count(),
        ];
    }

    public static function daysLeft(Tenant $tenant): ?int
    {
        if (! $tenant->plan_expires_at) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInDays($tenant->plan_expires_at, false)));
    }

    public static function upgradeUrl(Tenant $tenant): string
    {
        $text = rawurlencode("Halo Kasira, saya ingin upgrade paket untuk toko {$tenant->name} ({$tenant->slug}).");

        return 'https://wa.me/'.self::settings()['contact_whatsapp'].'?text='.$text;
    }
}

<?php

namespace App\Filament\Pages\Settings;

use App\Services\Plan;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Paket aktif tenant, sisa masa berlaku, pemakaian batas, dan perbandingan paket. Upgrade masih lewat WhatsApp sales.
 */
class Subscription extends Page
{
    protected string $view = 'filament.pages.settings.subscription';

    protected static ?string $title = 'Langganan';

    protected static ?string $navigationLabel = 'Langganan';

    protected static ?string $slug = 'subscription';

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasAnyRole(['super_admin', 'owner', 'kepala_toko']) || $user->can('View:Subscription'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $tenant = Filament::getTenant();

        return [
            'tenant' => $tenant,
            'planKey' => Plan::key($tenant),
            'planName' => Plan::name($tenant),
            'daysLeft' => Plan::daysLeft($tenant),
            'usage' => Plan::usage($tenant),
            'limits' => ['products' => Plan::limit($tenant, 'products'), 'tables' => Plan::limit($tenant, 'tables'), 'users' => Plan::limit($tenant, 'users')],
            'plans' => Plan::all(),
            'featureLabels' => Plan::settings()['feature_labels'],
            'upgradeUrl' => Plan::upgradeUrl($tenant),
        ];
    }
}

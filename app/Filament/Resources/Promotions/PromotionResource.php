<?php

namespace App\Filament\Resources\Promotions;

use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Resources\Promotions\Schemas\PromotionForm;
use App\Filament\Resources\Promotions\Tables\PromotionsTable;
use App\Models\Promotion;
use App\Services\Plan;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Promo';

    protected static ?string $modelLabel = 'Promo';

    protected static ?string $pluralModelLabel = 'Promo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    public static function form(Schema $schema): Schema
    {
        return PromotionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PromotionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/create'),
            'edit' => EditPromotion::route('/{record}/edit'),
        ];
    }

    /**
     * Promo diatur pemilik/kepala toko; tanpa izin Shield per-aksi seperti TenantResource.
     */
    protected static function managesPromotions(): bool
    {
        $user = auth()->user();

        return (bool) $user && ($user->hasAnyRole(['super_admin', 'owner', 'kepala_toko']) || $user->can('ViewAny:Promotion')) && Plan::allows(Filament::getTenant(), 'promos');
    }

    public static function canViewAny(): bool
    {
        return static::managesPromotions();
    }

    public static function canCreate(): bool
    {
        return static::managesPromotions();
    }

    public static function canEdit($record): bool
    {
        return static::managesPromotions();
    }

    public static function canDelete($record): bool
    {
        return static::managesPromotions();
    }

    public static function canDeleteAny(): bool
    {
        return static::managesPromotions();
    }
}

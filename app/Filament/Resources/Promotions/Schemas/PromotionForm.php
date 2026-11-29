<?php

namespace App\Filament\Resources\Promotions\Schemas;

use App\Models\Category;
use App\Models\Product;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class PromotionForm
{
    public static function configure(Schema $schema): Schema
    {
        $tenantId = fn (): ?int => Filament::getTenant()?->id;

        return $schema
            ->components([
                Section::make('Promo')
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label('Nama promo')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('code')
                            ->label('Kode voucher')
                            ->helperText('Isi hanya untuk voucher; promo tanpa kode berlaku otomatis.')
                            ->maxLength(40)
                            ->live(onBlur: true)
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('tenant_id', $tenantId())),

                        Select::make('type')
                            ->label('Jenis potongan')
                            ->options(['percent' => 'Persen (%)', 'fixed' => 'Nominal (Rp)'])
                            ->default('percent')
                            ->required()
                            ->live(),

                        TextInput::make('value')
                            ->label('Besar potongan')
                            ->numeric()
                            ->minValue(0)
                            ->required(),

                        TextInput::make('max_discount')
                            ->label('Maksimal potongan (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->visible(fn (Get $get): bool => $get('type') === 'percent'),

                        TextInput::make('min_subtotal')
                            ->label('Minimal belanja (Rp)')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),

                        Select::make('applies_to')
                            ->label('Berlaku untuk')
                            ->options(['order' => 'Total transaksi', 'items' => 'Per produk'])
                            ->default('order')
                            ->required()
                            ->live(),

                        Select::make('category_id')
                            ->label('Hanya kategori')
                            ->options(fn () => Category::query()->where('tenant_id', $tenantId())->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->visible(fn (Get $get): bool => $get('applies_to') === 'items'),

                        Select::make('product_id')
                            ->label('Hanya produk')
                            ->options(fn () => Product::query()->where('tenant_id', $tenantId())->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->visible(fn (Get $get): bool => $get('applies_to') === 'items'),

                        Toggle::make('member_only')
                            ->label('Khusus member'),

                        TextInput::make('usage_limit')
                            ->label('Kuota pemakaian')
                            ->helperText('Jumlah transaksi maksimal; kosongkan untuk tanpa batas. Promo per produk tanpa kode tidak punya kuota.')
                            ->numeric()
                            ->minValue(1)
                            ->nullable()
                            // Pemakaian dihitung dari sales.promotion_id, yang hanya diisi oleh voucher dan promo per transaksi
                            ->visible(fn (Get $get): bool => $get('applies_to') === 'order' || filled($get('code'))),

                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                    ]),

                Section::make('Jadwal')
                    ->description('Kosongkan untuk berlaku setiap saat. Jam dinilai pada zona waktu toko.')
                    ->columns(2)
                    ->components([
                        CheckboxList::make('days')
                            ->label('Hari')
                            ->options([1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'])
                            ->columns(4)
                            ->columnSpanFull(),

                        TimePicker::make('start_time')
                            ->label('Jam mulai')
                            ->seconds(false)
                            ->requiredWith('end_time'),

                        TimePicker::make('end_time')
                            ->label('Jam selesai')
                            ->seconds(false)
                            ->requiredWith('start_time'),

                        DatePicker::make('starts_at')
                            ->label('Tanggal mulai'),

                        DatePicker::make('ends_at')
                            ->label('Tanggal berakhir')
                            ->afterOrEqual('starts_at'),
                    ]),
            ]);
    }
}

<?php

namespace App\Filament\Resources\Promotions\Tables;

use App\Models\Promotion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PromotionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Promo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('code')
                    ->label('Kode')
                    ->placeholder('Otomatis')
                    ->searchable(),

                TextColumn::make('value')
                    ->label('Potongan')
                    ->formatStateUsing(fn (Promotion $record): string => $record->type === 'percent'
                        ? rtrim(rtrim(number_format((float) $record->value, 2, '.', ''), '0'), '.').'%'
                        : 'Rp '.number_format((float) $record->value, 0, ',', '.')),

                TextColumn::make('applies_to')
                    ->label('Berlaku')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'items' ? 'Per produk' : 'Transaksi'),

                TextColumn::make('schedule')
                    ->label('Jadwal')
                    ->state(fn (Promotion $record): string => self::schedule($record)),

                TextColumn::make('sales_count')
                    ->label('Dipakai')
                    ->counts('sales')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function schedule(Promotion $record): string
    {
        $parts = [];
        $dayNames = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

        if (is_array($record->days) && $record->days !== []) {
            $parts[] = implode(', ', array_map(fn ($d) => $dayNames[(int) $d] ?? $d, $record->days));
        }
        if ($record->start_time && $record->end_time) {
            $parts[] = substr((string) $record->start_time, 0, 5).'–'.substr((string) $record->end_time, 0, 5);
        }
        if ($record->starts_at || $record->ends_at) {
            $parts[] = ($record->starts_at?->format('d/m/y') ?? '…').' s/d '.($record->ends_at?->format('d/m/y') ?? '…');
        }

        return $parts === [] ? 'Setiap saat' : implode(' · ', $parts);
    }
}

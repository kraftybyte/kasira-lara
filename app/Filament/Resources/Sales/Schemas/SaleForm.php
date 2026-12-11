<?php

namespace App\Filament\Resources\Sales\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Hanya catatan yang boleh diubah. Status, metode bayar, dan angka uang ditulis oleh POS/gateway dan dibatalkan lewat SaleCancellationService.
 */
class SaleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Catatan')
                    ->schema([
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3),
                    ]),
            ]);
    }
}

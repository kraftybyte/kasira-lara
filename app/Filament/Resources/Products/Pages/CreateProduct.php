<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\Plan;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function beforeCreate(): void
    {
        if ($message = Plan::limitExceeded(Filament::getTenant(), 'products')) {
            Notification::make()->title($message)->danger()->send();
            $this->halt();
        }
    }
}

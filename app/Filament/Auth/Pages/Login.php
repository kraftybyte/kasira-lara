<?php

namespace App\Filament\Auth\Pages;

use App\Models\AppSetting;

class Login extends \Filament\Auth\Pages\Login
{
    public function getTitle(): string
    {
        $appSetting = AppSetting::first();

        return $appSetting?->app_name ?? 'KasirAja';
    }

    public function getBrandLogo(): ?string
    {
        $logo = AppSetting::filePath(AppSetting::first()?->app_logo);

        return $logo ? url('storage/'.$logo) : null;
    }

    public function getBrandLogoHeight(): ?string
    {
        return '2.5rem';
    }

    public function getHeading(): ?string
    {
        return null;
    }
}

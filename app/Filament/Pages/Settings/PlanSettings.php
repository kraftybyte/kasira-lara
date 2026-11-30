<?php

namespace App\Filament\Pages\Settings;

use App\Models\AppSetting;
use App\Services\Plan;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Harga, batas, dan fitur tiap paket (super admin). Disimpan di app_settings.plans_config, menimpa bawaan config/plans.php.
 */
class PlanSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.settings.plan-settings';

    protected static ?string $title = 'Paket & Harga';

    protected static ?string $navigationLabel = 'Paket & Harga';

    protected static ?string $slug = 'plan-settings';

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedTag;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('super_admin') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $settings = Plan::settings();

        $this->form->fill([
            'trial_days' => $settings['trial_days'],
            'contact_whatsapp' => $settings['contact_whatsapp'],
            'plans' => $settings['plans'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $limitInput = fn (string $plan, string $key, string $label) => TextInput::make("plans.{$plan}.limits.{$key}")
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->nullable()
            ->placeholder('Tanpa batas');

        $sections = [
            Section::make('Umum')
                ->columns(2)
                ->schema([
                    TextInput::make('trial_days')->label('Masa coba Pro untuk tenant baru (hari)')->numeric()->minValue(0)->required(),
                    TextInput::make('contact_whatsapp')->label('WhatsApp sales (format 62xxx)')->helperText('Dipakai tombol Upgrade di halaman Langganan.')->required()->maxLength(20),
                ]),
        ];

        foreach (Plan::settings()['plans'] as $key => $plan) {
            $sections[] = Section::make($plan['name'])
                ->description('Kunci paket: '.$key)
                ->columns(2)
                ->collapsible()
                ->schema([
                    TextInput::make("plans.{$key}.name")->label('Nama paket')->required()->maxLength(40),
                    TextInput::make("plans.{$key}.tagline")->label('Tagline')->maxLength(80),
                    TextInput::make("plans.{$key}.price_month")->label('Harga per bulan')->prefix('Rp')->numeric()->minValue(0)->required(),
                    TextInput::make("plans.{$key}.price_year")->label('Harga per tahun')->prefix('Rp')->numeric()->minValue(0)->helperText('0 = tidak ditawarkan')->required(),
                    Fieldset::make('Batas (kosongkan = tanpa batas)')
                        ->columns(5)
                        ->schema([
                            $limitInput($key, 'users', 'Pengguna'),
                            $limitInput($key, 'products', 'Produk'),
                            $limitInput($key, 'tables', 'Meja'),
                            $limitInput($key, 'branches', 'Cabang'),
                            $limitInput($key, 'report_days', 'Riwayat laporan (hari)'),
                        ]),
                    CheckboxList::make("plans.{$key}.features")
                        ->label('Fitur')
                        ->options(Plan::settings()['feature_labels'])
                        ->columns(2)
                        ->columnSpanFull(),
                ]);
        }

        return $schema->statePath('data')->schema($sections);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        foreach ($data['plans'] as $key => $plan) {
            $data['plans'][$key]['price_month'] = (int) $plan['price_month'];
            $data['plans'][$key]['price_year'] = (int) $plan['price_year'];
            $data['plans'][$key]['features'] = array_values($plan['features'] ?? []);
            $data['plans'][$key]['limits'] = array_map(fn ($value) => $value === null || $value === '' ? null : (int) $value, $plan['limits']);
        }

        AppSetting::firstOrCreate(['id' => 1])->update(['plans_config' => [
            'trial_days' => (int) $data['trial_days'],
            'contact_whatsapp' => preg_replace('/\D/', '', (string) $data['contact_whatsapp']),
            'plans' => $data['plans'],
        ]]);

        Notification::make()->title('Paket & harga tersimpan')->success()->send();
    }
}

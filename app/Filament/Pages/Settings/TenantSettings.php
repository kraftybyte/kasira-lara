<?php

namespace App\Filament\Pages\Settings;

use App\Models\AppSetting;
use App\Models\TenantSetting;
use App\Services\PaywuzService;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use UnitEnum;

class TenantSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.settings.tenant-settings';

    protected static ?string $title = 'Pengaturan Toko';

    protected static ?string $slug = 'settings';

    protected static bool $shouldRegisterNavigation = true;

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|array $accessOwnership = ['owner', 'super_admin'];

    public ?array $data = [];

    public TenantSetting $settings;

    #[Locked]
    public bool $canEditPaywuz = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Peran bawaan, atau izin "View:TenantSettings" yang dicentang di halaman Akses
        return $user->hasAnyRole(['super_admin', 'owner']) || $user->can('View:TenantSettings');
    }

    public function mount(): void
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            abort(403);
        }

        // Check if user is super_admin (can edit Paywuz settings)
        $user = auth()->user();
        $this->canEditPaywuz = $user && $user->hasRole('super_admin');

        $this->settings = TenantSetting::getOrCreateForTenant($tenant->id);

        $this->data = [
            'store_name' => $this->settings->store_name ?? $tenant->name,
            'address' => $this->settings->address,
            'phone' => $this->settings->phone,
            'email' => $this->settings->email,

            'show_logo' => $this->settings->show_logo ?? true,
            'show_address' => $this->settings->show_address ?? true,
            'show_phone' => $this->settings->show_phone ?? true,
            'show_customer' => $this->settings->show_customer ?? true,
            'show_cashier' => $this->settings->show_cashier ?? true,
            'show_invoice_number' => $this->settings->show_invoice_number ?? true,
            'show_payment_method' => $this->settings->show_payment_method ?? true,
            'show_footer' => $this->settings->show_footer ?? true,
            'footer_text' => $this->settings->footer_text ?? 'Terima kasih atas kunjungan Anda!',
            'tax_rate' => $this->settings->tax_rate ?? 0,
            'show_tax' => $this->settings->show_tax ?? false,

            'paywuz_enabled' => $this->settings->paywuz_enabled ?? false,
            'paywuz_merchant_name' => $this->settings->paywuz_merchant_name ?? 'KasirAja',
            // Kunci hanya dikirim ke browser super_admin
            'paywuz_api_key' => $this->canEditPaywuz ? $this->settings->paywuz_api_key : null,
            'paywuz_fee_by_merchant' => $this->settings->paywuz_fee_by_merchant ?? false,

            'bank_name' => $this->settings->bank_name,
            'bank_account' => $this->settings->bank_account,
            'bank_account_name' => $this->settings->bank_account_name,
            // Halaman ini mengisi $this->data langsung (bukan form->fill), jadi hidrasi FileUpload tidak jalan:
            // state harus sudah berbentuk [uuid => jalur] seperti yang dipakai komponen
            'logo' => ($logo = $this->settings->logoPath()) ? [(string) Str::uuid() => $logo] : [],
            'bank_qr_image' => ($qr = AppSetting::filePath($this->settings->bank_qr_image)) ? [(string) Str::uuid() => $qr] : [],

            // Payment Methods Enabled
            'payment_qris_auto' => $this->settings->payment_qris_auto ?? true,
            'payment_va' => $this->settings->payment_va ?? true,
            'payment_transfer' => $this->settings->payment_transfer ?? true,
            'payment_qris_manual' => $this->settings->payment_qris_manual ?? true,
            'payment_cash' => $this->settings->payment_cash ?? true,
            'payment_edc' => $this->settings->payment_edc ?? true,
            'kitchen_sop_minutes' => $this->settings->kitchen_sop_minutes ?? 15,

            // QR Meja Payment Methods
            'table_qr_qris_auto' => $this->settings->table_qr_qris_auto ?? true,
            'table_qr_va' => $this->settings->table_qr_va ?? true,
            'table_qr_pay_at_counter' => $this->settings->table_qr_pay_at_counter ?? true,
        ];
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->statePath('data')
            ->schema([
                Tabs::make('settings_tabs')
                    ->tabs([
                        Tab::make('store')
                            ->label('Informasi Toko')
                            ->icon('heroicon-o-building-storefront')
                            ->schema([
                                Section::make('Informasi Dasar')
                                    ->schema([
                                        TextInput::make('store_name')
                                            ->label('Nama Toko'),

                                        TextInput::make('phone')
                                            ->label('Nomor Telepon'),

                                        TextInput::make('email')
                                            ->label('Email'),
                                    ]),

                                Section::make('Alamat')
                                    ->schema([
                                        Textarea::make('address')
                                            ->label('Alamat')
                                            ->rows(2),
                                    ]),
                            ]),

                        Tab::make('receipt')
                            ->label('Pengaturan Struk')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                Section::make('Logo Toko')
                                    ->schema([
                                        Group::make([
                                            FileUpload::make('logo')
                                                ->label('')
                                                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                                                ->imagePreviewHeight(100)
                                                ->directory('receipt-logos')
                                                ->model($this->settings),
                                        ])->columns(2),
                                    ]),

                                Section::make('Tampilan')
                                    ->schema([
                                        Toggle::make('show_logo')
                                            ->label('Logo'),

                                        Toggle::make('show_address')
                                            ->label('Alamat'),

                                        Toggle::make('show_phone')
                                            ->label('Telepon'),

                                        Toggle::make('show_customer')
                                            ->label('Pelanggan'),

                                        Toggle::make('show_cashier')
                                            ->label('Kasir'),

                                        Toggle::make('show_invoice_number')
                                            ->label('Invoice'),

                                        Toggle::make('show_payment_method')
                                            ->label('Metode Bayar'),
                                    ])->columns(2),

                                Section::make('Lainnya')
                                    ->schema([
                                        Toggle::make('show_footer')
                                            ->label('Footer Pesanan'),

                                        Textarea::make('footer_text')
                                            ->label('Teks Footer')
                                            ->rows(2)
                                            ->visible(fn (callable $get) => $get('show_footer')),

                                        Toggle::make('show_tax')
                                            ->label('Tampilkan Pajak'),

                                        TextInput::make('tax_rate')
                                            ->label('Tarif Pajak (%)')
                                            ->numeric()
                                            ->suffix('%')
                                            ->visible(fn (callable $get) => $get('show_tax')),
                                    ]),
                            ]),

                        Tab::make('payment')
                            ->label('Payment')
                            ->icon('heroicon-o-credit-card')
                            ->schema([
                                Section::make('Paywuz QRIS')
                                    ->schema([
                                        Toggle::make('paywuz_enabled')
                                            ->label('Aktifkan Paywuz')
                                            ->disabled(fn () => ! $this->canEditPaywuz)
                                            ->live(),

                                        TextInput::make('paywuz_merchant_name')
                                            ->label('Nama Merchant')
                                            ->disabled(fn () => ! $this->canEditPaywuz)
                                            ->visible(fn (callable $get) => $get('paywuz_enabled') === true),

                                        TextInput::make('paywuz_api_key')
                                            ->label('API Key')
                                            ->password()
                                            ->revealable()
                                            ->disabled(fn () => ! $this->canEditPaywuz)
                                            ->visible(fn (callable $get) => $get('paywuz_enabled') === true),

                                        Toggle::make('paywuz_fee_by_merchant')
                                            ->label('Tanggung Biaya Admin')
                                            ->helperText('PILIH = Tenant menyerap biaya admin. OFF = Biaya admin ditambahkan ke tagihan customer.')
                                            ->visible(fn (callable $get) => $get('paywuz_enabled') === true),

                                        Placeholder::make('paywuz_help')
                                            ->label('Panduan')
                                            ->content(fn () => view('filament.pages.settings.partials.paywuz-help'))
                                            ->visible(fn (callable $get) => $get('paywuz_enabled') === true),
                                    ]),

                                Section::make('')
                                    ->schema([
                                        Placeholder::make('test_connection')
                                            ->label('')
                                            ->content(view('filament.pages.settings.partials.test-connection-button')),
                                    ]),

                                Section::make('Metode Pembayaran di POS')
                                    ->description('Pilih metode pembayaran yang muncul di kasir')
                                    ->schema([
                                        Toggle::make('payment_qris_auto')
                                            ->label('QR Otomatis (Payment Gateway)'),

                                        Toggle::make('payment_va')
                                            ->label('Virtual Account'),

                                        Toggle::make('payment_transfer')
                                            ->label('Transfer Manual'),

                                        Toggle::make('payment_qris_manual')
                                            ->label('QRIS Manual (Upload)'),

                                        Toggle::make('payment_cash')
                                            ->label('Cash / Tunai'),

                                        Toggle::make('payment_edc')
                                            ->label('EDC (kartu debit/kredit dan QR lewat mesin EDC)'),
                                    ])->columns(2),

                                Section::make('QR Meja')
                                    ->description('Pilih metode pembayaran saat pelanggan scan QR meja')
                                    ->schema([
                                        Toggle::make('table_qr_qris_auto')
                                            ->label('QRIS Otomatis'),

                                        Toggle::make('table_qr_va')
                                            ->label('Virtual Account'),

                                        Toggle::make('table_qr_pay_at_counter')
                                            ->label('Bayar di Kasir'),
                                    ])->columns(3),

                                Section::make('Dapur')
                                    ->description('Batas waktu pesanan menunggu di dapur')
                                    ->schema([
                                        TextInput::make('kitchen_sop_minutes')
                                            ->label('SOP waktu pesanan')
                                            ->numeric()
                                            ->minValue(1)
                                            ->maxValue(240)
                                            ->suffix('menit')
                                            ->required()
                                            ->helperText('Pesanan yang menunggu lebih lama dari ini jadi merah di Dapur dan muncul sebagai pemberitahuan di atas.'),
                                    ])->columns(3),
                            ]),

                        Tab::make('bank')
                            ->label('Rekening Bank')
                            ->icon('heroicon-o-building-library')
                            ->schema([
                                Section::make('Informasi Rekening')
                                    ->description('Digunakan untuk pembayaran Transfer Manual')
                                    ->schema([
                                        TextInput::make('bank_name')
                                            ->label('Nama Bank')
                                            ->placeholder('Contoh: BCA, Mandiri, BNI'),

                                        TextInput::make('bank_account')
                                            ->label('Nomor Rekening')
                                            ->placeholder('Contoh: 1234567890'),

                                        TextInput::make('bank_account_name')
                                            ->label('Nama Pemilik Rekening')
                                            ->placeholder('Contoh: Toko Sejahtera'),
                                    ]),

                                Section::make('QR Code Pembayaran')
                                    ->schema([
                                        Group::make([
                                            FileUpload::make('bank_qr_image')
                                                ->label('')
                                                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                                                ->imagePreviewHeight(150)
                                                ->directory('bank-qr-codes')
                                                ->model($this->settings),
                                        ])->columns(2),
                                    ]),

                            ]),

                        Tab::make('about')
                            ->label('Tentang')
                            ->icon('heroicon-o-information-circle')
                            ->schema([
                                Section::make('')
                                    ->schema([
                                        Placeholder::make('app_name')
                                            ->label('Aplikasi')
                                            ->content('KasirAja - POS System'),

                                        Placeholder::make('version')
                                            ->label('Versi')
                                            ->content('1.0.0'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->data;
        $fileState = $this->form->getState();

        $tenant = Filament::getTenant();
        if (! $tenant) {
            abort(403);
        }

        $user = auth()->user();
        $roles = $user ? $user->getRoleNames()->toArray() : [];
        $isOwner = in_array('owner', $roles);
        $isSuperAdmin = in_array('super_admin', $roles);

        if (! $isOwner && ! $isSuperAdmin) {
            Notification::make()
                ->title('Akses Ditolak')
                ->body('Hanya owner atau super_admin yang dapat mengubah pengaturan.')
                ->danger()
                ->send();

            return;
        }

        try {
            // Common fields (owner & super_admin can edit)
            $this->settings->store_name = $data['store_name'] ?? null;
            $this->settings->address = $data['address'] ?? null;
            $this->settings->phone = $data['phone'] ?? null;
            $this->settings->email = $data['email'] ?? null;
            $this->settings->show_logo = $data['show_logo'] ?? false;
            $this->settings->show_address = $data['show_address'] ?? false;
            $this->settings->show_phone = $data['show_phone'] ?? false;
            $this->settings->show_customer = $data['show_customer'] ?? false;
            $this->settings->show_cashier = $data['show_cashier'] ?? false;
            $this->settings->show_invoice_number = $data['show_invoice_number'] ?? false;
            $this->settings->show_payment_method = $data['show_payment_method'] ?? false;
            $this->settings->show_footer = $data['show_footer'] ?? false;
            $this->settings->footer_text = $data['footer_text'] ?? null;
            $this->settings->tax_rate = $data['tax_rate'] ?? 0;
            $this->settings->show_tax = $data['show_tax'] ?? false;

            // Paywuz toggle (owner & super_admin can edit)
            $this->settings->paywuz_enabled = $data['paywuz_enabled'] ?? false;

            // Paywuz settings - ONLY super_admin can edit API Key
            if ($isSuperAdmin) {
                $this->settings->paywuz_merchant_name = $data['paywuz_merchant_name'] ?? null;
                $this->settings->paywuz_api_key = $data['paywuz_api_key'] ?? null;
            }

            // Fee by merchant - owner & super_admin can edit
            $this->settings->paywuz_fee_by_merchant = $data['paywuz_fee_by_merchant'] ?? false;

            // Bank account fields (owner & super_admin can edit)
            $this->settings->bank_name = $data['bank_name'] ?? null;
            $this->settings->bank_account = $data['bank_account'] ?? null;
            $this->settings->bank_account_name = $data['bank_account_name'] ?? null;
            // File unggahan baru tersimpan ke disk saat form di-dehydrate, jadi jalur finalnya diambil dari getState()
            $this->settings->logo = AppSetting::filePath($fileState['logo'] ?? null);
            $this->settings->bank_qr_image = AppSetting::filePath($fileState['bank_qr_image'] ?? null);

            // Payment Methods Enabled
            $this->settings->payment_qris_auto = $data['payment_qris_auto'] ?? false;
            $this->settings->payment_va = $data['payment_va'] ?? false;
            $this->settings->payment_transfer = $data['payment_transfer'] ?? false;
            $this->settings->payment_qris_manual = $data['payment_qris_manual'] ?? false;
            $this->settings->payment_cash = $data['payment_cash'] ?? false;
            $this->settings->payment_edc = $data['payment_edc'] ?? false;
            $this->settings->kitchen_sop_minutes = max(1, (int) ($data['kitchen_sop_minutes'] ?? 15));

            // QR Meja Payment Methods
            $this->settings->table_qr_qris_auto = $data['table_qr_qris_auto'] ?? false;
            $this->settings->table_qr_va = $data['table_qr_va'] ?? false;
            $this->settings->table_qr_pay_at_counter = $data['table_qr_pay_at_counter'] ?? false;

            $this->settings->save();

            // Also update Tenant name if store_name changed
            if (! empty($data['store_name']) && $tenant->name !== $data['store_name']) {
                $tenant->update(['name' => $data['store_name']]);
            }

            Notification::make()
                ->title('Berhasil')
                ->body('Pengaturan berhasil disimpan.')
                ->success()
                ->send();

        } catch (\Exception $e) {
            Notification::make()
                ->title('Gagal')
                ->body('Error: '.$e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function testPaywuzConnection(): void
    {
        $apiKey = $this->canEditPaywuz ? ($this->data['paywuz_api_key'] ?? null) : $this->settings->paywuz_api_key;

        if (empty($apiKey)) {
            Notification::make()
                ->title('API Key Kosong')
                ->body('Masukkan API Key terlebih dahulu.')
                ->warning()
                ->send();

            return;
        }

        try {
            $check = PaywuzService::checkApiKey($apiKey);

            if ($check['ok']) {
                Notification::make()
                    ->title('Koneksi Berhasil')
                    ->body('API Key diterima Paywuz. Pastikan Webhook URL di dashboard Paywuz diisi: '.route('webhook.paywuz'))
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title('Koneksi Gagal')
                    ->body(match ($check['status']) {
                        401 => 'API Key ditolak Paywuz (HTTP 401). Salin ulang key dari halaman proyek di dashboard Paywuz (awalan pk_live_ untuk produksi, pk_sand_ untuk sandbox), tanpa spasi.',
                        403 => 'Key diterima tapi proyek/akun Paywuz tidak aktif (HTTP 403).',
                        default => 'Paywuz menjawab HTTP '.$check['status'].'. Coba lagi beberapa saat.',
                    })
                    ->danger()
                    ->send();
            }
        } catch (\Exception $e) {
            Notification::make()
                ->title('Koneksi Gagal')
                ->body('Tidak dapat terhubung ke Paywuz: '.$e->getMessage())
                ->danger()
                ->send();
        }
    }
}

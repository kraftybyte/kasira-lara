<?php

namespace App\Filament\Pages;

use App\Models\AppSetting;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\Table;
use App\Models\TenantSetting;
use App\Services\PaywuzService;
use App\Services\Plan;
use App\Services\PromotionEngine;
use App\Services\ReceiptText;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Throwable;

class POS extends Page
{
    protected string $view = 'filament.pages.p-o-s';

    protected static ?string $title = 'POS';

    protected static ?string $slug = 'pos';

    protected static bool $shouldRegisterNavigation = true;

    protected static ?int $navigationSort = 2;

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Peran bawaan, atau izin "View:Pos" yang dicentang di halaman Akses
        return $user->hasAnyRole(['super_admin', 'owner', 'kepala_toko', 'cashier']) || $user->can('View:Pos');
    }

    /**
     * Header dirender di dalam konten (lihat view) agar tinggi halaman POS bisa dikunci satu layar.
     */
    public function getHeader(): ?View
    {
        return null;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | POS STATE
    |--------------------------------------------------------------------------
    */

    #[Locked]
    public array $cart = [];

    public string $search = '';

    public ?int $customerId = null;

    /** Nama pembeli tanpa akun pelanggan (bawa pulang / tanpa meja); tampil di struk, checker, dan kartu dapur */
    public ?string $customerName = null;

    public string $paymentMethod = 'cash';

    public float|int|string $paidAmount = 0;

    public string $paymentNotes = '';

    public float|int|string $manualDiscount = 0;

    public string $manualDiscountType = 'amount';

    public string $voucherCode = '';

    #[Locked]
    public ?string $appliedVoucher = null;

    public ?string $voucherMessage = null;

    /** @var array<string, mixed> Transaksi terakhir yang lunas, ditampilkan layar pelanggan selama beberapa detik */
    #[Locked]
    public array $lastPaidDisplay = [];

    /** @var array<string, mixed>|null */
    private ?array $pricingMemo = null;

    private string $pricingMemoKey = '';

    private ?PromotionEngine $promotionEngine = null;

    private ?int $promotionEngineCustomerId = null;

    public bool $showCheckout = false;

    public bool $showAddCustomer = false;

    public string $newCustomerName = '';

    public string $newCustomerEmail = '';

    public string $newCustomerPhone = '';

    public string $customerSearch = '';

    public ?string $tableId = null;

    #[Locked]
    public ?string $activeTableId = null;

    #[Locked]
    public ?int $currentBillId = null;

    public ?int $selectedCategoryId = null;

    #[Locked]
    public ?int $reservationId = null;

    public bool $showModifierModal = false;

    #[Locked]
    public ?int $modifierProductId = null;

    /** Kunci baris keranjang yang modifiernya sedang diubah; null = produk baru. */
    #[Locked]
    public ?string $modifierCartKey = null;

    #[Locked]
    public array $selectedModifiers = [];

    public string $modifierNotes = '';

    // QRIS Payment Properties
    #[Locked]
    public ?string $qrisTransactionId = null;

    public ?string $qrisImageUrl = null;

    public bool $isGeneratingQr = false;

    public bool $isCheckingPayment = false;

    #[Locked]
    public ?Sale $currentQrisSale = null;

    // Virtual Account Payment Properties
    #[Locked]
    public ?string $vaTransactionId = null;

    public ?string $vaAccountNumber = null;

    public ?string $vaBankCode = null;

    public ?string $vaBankName = null;

    public ?string $vaExpiryTime = null;

    public ?string $vaPaymentUrl = null;

    public bool $isGeneratingVa = false;

    public bool $isCheckingVaPayment = false;

    #[Locked]
    public ?Sale $currentVaSale = null;

    public bool $qrisPaymentConfirmed = false;

    public bool $vaPaymentConfirmed = false;

    // Bulk Counter Mode
    #[Locked]
    public bool $isBulkCounterMode = false;

    #[Locked]
    public array $bulkCounterSaleIds = [];

    /*
    |--------------------------------------------------------------------------
    | MOUNT
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        // Check for bulk counter payment FIRST (before selectTable)
        $bulk = request()->query('bulk');
        if ($bulk === 'counter') {
            $this->loadBulkCounterOrdersFromUrl();

            // If bulk load succeeded, skip selectTable
            if ($this->isBulkCounterMode) {
                return;
            }
        }

        // Handle table parameter from URL
        $tableId = request()->query('table');

        if ($tableId) {
            $this->selectTable((int) $tableId);
        }

        // Bill atas nama dari halaman Meja
        $billId = request()->query('bill');

        if ($billId) {
            $this->openNamedBill((int) $billId);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD BULK COUNTER ORDERS FROM URL
    |--------------------------------------------------------------------------
    */

    public function loadBulkCounterOrdersFromUrl(): void
    {
        $saleIdsString = request()->query('sale_ids');
        $tableId = request()->query('table');

        // Need sale_ids to load
        if (empty($saleIdsString)) {
            return;
        }

        // Parse sale IDs from comma-separated string
        $saleIds = array_map('intval', explode(',', $saleIdsString));
        $saleIds = array_filter($saleIds);

        if (empty($saleIds)) {
            return;
        }

        $this->isBulkCounterMode = true;
        $this->bulkCounterSaleIds = $saleIds;

        // CRITICAL: Reset currentBillId to prevent stale bill reference
        // from previous POS session (e.g., user previously selected a table)
        // from causing wrong branch in processPayment()
        $this->currentBillId = null;

        // Set table ID if provided
        if (! empty($tableId)) {
            $this->tableId = (string) $tableId;
            $this->activeTableId = (string) $tableId;
        }

        // Load counter orders into cart
        $this->cart = [];

        // SECURITY: Validate tenant_id to prevent cross-tenant access
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return;
        }

        $sales = Sale::whereIn('id', $saleIds)
            ->where('tenant_id', $tenant->id)
            ->where('payment_method', 'counter')
            ->with(['items.product', 'items.modifiers'])
            ->get();

        $this->cart = $this->cartFromSales($sales);

        // Set to cash payment method
        $this->paymentMethod = 'cash';
        $this->paidAmount = $this->total;

        // Open checkout
        $this->showCheckout = true;
    }

    public function getStoreBankNameProperty(): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return null;
        }

        $settings = TenantSetting::where('tenant_id', $tenant->id)->first();

        return $settings?->bank_name ?? $tenant->name ?? 'Toko';
    }

    public function getStoreBankAccountProperty(): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return null;
        }

        $settings = TenantSetting::where('tenant_id', $tenant->id)->first();

        return $settings?->bank_account;
    }

    public function getStoreBankAccountNameProperty(): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return null;
        }

        $settings = TenantSetting::where('tenant_id', $tenant->id)->first();

        return $settings?->bank_account_name;
    }

    public function getStoreBankQrImageProperty(): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return null;
        }

        $settings = TenantSetting::where('tenant_id', $tenant->id)->first();

        $qrPath = AppSetting::filePath($settings?->bank_qr_image);

        if (empty($qrPath)) {
            return null;
        }

        // If it's stored as a direct path string
        if (is_string($qrPath)) {
            return $qrPath;
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT METHODS ENABLED
    |--------------------------------------------------------------------------
    */

    public function getIsPaymentQrisAutoEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_qris_auto ?? true;
    }

    public function getIsPaymentVaEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_va ?? true;
    }

    public function getIsPaymentTransferEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_transfer ?? true;
    }

    public function getIsPaymentQrisManualEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_qris_manual ?? true;
    }

    public function getIsPaymentCashEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_cash ?? true;
    }

    public function getIsPaymentEdcEnabledProperty(): bool
    {
        $settings = TenantSetting::where('tenant_id', Filament::getTenant()?->id)->first();

        return $settings?->payment_edc ?? true;
    }

    /*
    |--------------------------------------------------------------------------
    | MODIFIER MODAL
    |--------------------------------------------------------------------------
    */

    public function openModifierModal(int $productId, ?string $cartKey = null): void
    {
        $line = $this->cart[$cartKey ?? ''] ?? null;

        // Baris yang sudah tersimpan di bill tidak diubah dari keranjang; pilihannya jadi baris baru
        if (! empty($line['sale_item_id'])) {
            $line = null;
        }

        $this->modifierProductId = $productId;
        $this->modifierCartKey = $line ? $cartKey : null;
        $this->showModifierModal = true;
        $this->selectedModifiers = $line['modifiers'] ?? [];
        $this->modifierNotes = (string) ($line['notes'] ?? '');
    }

    public function closeModifierModal(): void
    {
        $this->showModifierModal = false;
        $this->modifierProductId = null;
        $this->modifierCartKey = null;
        $this->selectedModifiers = [];
        $this->modifierNotes = '';
    }

    public function toggleModifier(array $modifier): void
    {
        $modifierId = $modifier['id'];

        // Check if it's an option modifier (radio) - only one allowed
        $modifierType = ProductModifier::find($modifierId)?->type ?? 'addon';

        if ($modifierType === 'option') {
            // Pilihan (radio): hanya satu, tambahan (addon) yang sudah dipilih tetap
            $optionIds = ProductModifier::where('product_id', $this->modifierProductId)->where('type', 'option')->pluck('id')->all();
            $this->selectedModifiers = array_values(array_filter($this->selectedModifiers, fn (array $m): bool => ! in_array($m['id'], $optionIds)));
            $this->selectedModifiers[] = $modifier;
        } else {
            // Toggle addon modifier
            $index = array_search($modifierId, array_column($this->selectedModifiers, 'id'));

            if ($index !== false) {
                unset($this->selectedModifiers[$index]);
                $this->selectedModifiers = array_values($this->selectedModifiers);
            } else {
                $this->selectedModifiers[] = $modifier;
            }
        }
    }

    public function saveModifiers(): void
    {
        if (! $this->modifierProductId) {
            $this->closeModifierModal();

            return;
        }

        $product = Product::find($this->modifierProductId);

        if (! $product) {
            $this->closeModifierModal();

            return;
        }

        $key = $this->modifierCartKey;

        if ($key !== null && isset($this->cart[$key])) {
            [$data, $total] = $this->resolveModifiers($product, $this->selectedModifiers);
            $this->cart[$key]['unit_price'] = (float) $product->selling_price + $total;
            $this->cart[$key]['notes'] = $this->modifierNotes !== '' ? $this->modifierNotes : null;
            $this->cart[$key]['modifiers'] = $data;
            $this->cart[$key]['is_variant'] = $data !== [] || $this->modifierNotes !== '';
            $this->recalculateCartItem($key);
            $this->dispatch('cart-updated');
        } else {
            $this->addToCartWithNotes($product, $this->modifierNotes, $this->selectedModifiers);
        }

        $this->closeModifierModal();
    }

    /**
     * Modifier pilihan yang benar-benar milik produk ini, beserta total tambahan harganya.
     *
     * @param  array<int, array{id: int|string}>  $modifiers
     * @return array{0: list<array{id: int, name: string, price: mixed}>, 1: float}
     */
    protected function resolveModifiers(Product $product, array $modifiers): array
    {
        $total = 0.0;
        $data = [];

        foreach ($modifiers as $mod) {
            $modifier = ProductModifier::where('product_id', $product->id)->find($mod['id']);

            if ($modifier) {
                $total += (float) ($modifier->price_adjustment ?? 0);
                $data[] = ['id' => $modifier->id, 'name' => $modifier->name, 'price' => $modifier->price_adjustment];
            }
        }

        return [$data, $total];
    }

    /*
    |--------------------------------------------------------------------------
    | ADD TO CART WITH NOTES (For modifier modal)
    |--------------------------------------------------------------------------
    */

    public function addToCartWithNotes(Product $product, ?string $notes = null, array $modifiers = []): void
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        $tenantId = (int) $tenant->getKey();

        if ((int) $product->tenant_id !== $tenantId) {
            Notification::make()
                ->title('Produk tidak valid')
                ->danger()
                ->send();

            return;
        }

        if ((int) $product->is_active !== 1) {
            Notification::make()
                ->title('Produk tidak aktif')
                ->danger()
                ->send();

            return;
        }

        if (
            $product->rate_type !== 'duration'
            && (float) ($product->fresh()?->stock ?? 0) < $this->quantityInCart((int) $product->id) + 1
        ) {
            Notification::make()
                ->title('Stok habis')
                ->body("Stok {$product->name} sudah habis.")
                ->danger()
                ->send();

            return;
        }

        $productId = (int) $product->id;

        [$modifierData, $modifierTotal] = $this->resolveModifiers($product, $modifiers);

        $sellingPrice = (float) $product->selling_price;
        $isDuration = $product->rate_type === 'duration';
        $itemPrice = $sellingPrice + $modifierTotal;

        // Check if product already in cart with different notes/modifiers
        if (isset($this->cart[$productId])) {
            $existing = $this->cart[$productId];
            $hasExistingNotes = ! empty($existing['notes']);
            $hasExistingMods = ! empty($existing['modifiers']);
            $hasNewNotes = ! empty($notes);
            $hasNewMods = ! empty($modifierData);

            // Create variant if NEW item has notes or modifiers (regardless of existing)
            if ($hasNewNotes || $hasNewMods) {
                // Use UUID to prevent key collision
                $newKey = $productId.'_'.Str::uuid()->toString();
                $this->cart[$newKey] = [
                    'product_id' => $productId,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_price' => $itemPrice,
                    'quantity' => 1,
                    'subtotal' => $itemPrice,
                    'total' => $itemPrice,
                    'is_duration' => $isDuration,
                    'rate_type' => $product->rate_type,
                    'rate' => (float) $product->rate,
                    'notes' => $notes,
                    'modifiers' => $modifierData,
                    'is_variant' => true,
                ];
                $this->dispatch('cart-updated');

                return;
            }

            // Just increment quantity if existing has no notes/mods
            $this->cart[$productId]['quantity'] += 1;
            $this->recalculateCartItem($productId);
            $this->dispatch('cart-updated');

            return;
        }

        // New product entry
        $this->cart[$productId] = [
            'product_id' => $productId,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => $itemPrice,
            'quantity' => 1,
            'subtotal' => $itemPrice,
            'total' => $itemPrice,
            'is_duration' => $isDuration,
            'rate_type' => $product->rate_type,
            'rate' => (float) $product->rate,
            'notes' => $notes,
            'modifiers' => $modifierData,
            'is_variant' => false,
        ];
        $this->dispatch('cart-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | ADD TO CART
    |--------------------------------------------------------------------------
    */

    /**
     * Struk teks untuk printer termal, 58 mm (32 kolom) dan 80 mm (48 kolom); perangkat memilih lebarnya.
     *
     * @return array{w32: array<int, string>, w48: array<int, string>, kitchen: array{w32: array<int, string>, w48: array<int, string>}|null}
     */
    protected function receiptPayload(Sale $sale): array
    {
        // Checker setelah struk hanya memuat item yang belum pernah masuk checker (bill meja sudah dicetak saat disimpan)
        $items = $sale->unprintedKitchenItems();

        return [
            'w32' => ReceiptText::lines($sale, 32),
            'w48' => ReceiptText::lines($sale, 48),
            'kitchen' => $items->isEmpty() ? null : ['w32' => ReceiptText::kitchenLines($sale, 32, $items), 'w48' => ReceiptText::kitchenLines($sale, 48, $items)],
        ];
    }

    public function addFirstMatch(): void
    {
        if (! filled($this->search)) {
            return;
        }

        $term = trim($this->search);
        $products = $this->products;
        $product = $products->first(fn (Product $product): bool => $product->barcode === $term || $product->sku === $term)
            ?? $products->first();

        if (! $product) {
            return;
        }

        $cartBefore = $this->cart;
        $this->addToCart($product);

        if ($this->cart !== $cartBefore) {
            $this->search = '';
        }
    }

    public function addToCart(Product $product): void
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {

            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        $tenantId = (int) $tenant->getKey();

        /*
        |--------------------------------------------------------------------------
        | PASTIKAN PRODUK MILIK TENANT
        |--------------------------------------------------------------------------
        */

        if ((int) $product->tenant_id !== $tenantId) {

            Notification::make()
                ->title('Produk tidak valid')
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | PRODUK AKTIF
        |--------------------------------------------------------------------------
        */

        if ((int) $product->is_active !== 1) {

            Notification::make()
                ->title('Produk tidak aktif')
                ->danger()
                ->send();

            return;
        }

        // Produk bermodifier: pilih modifiernya dulu di popup, baru masuk keranjang
        if ($product->modifiers()->exists()) {
            $this->openModifierModal((int) $product->id);

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | CEK STOK (HANYA UNTUK FIXED TYPE)
        |--------------------------------------------------------------------------
        */

        if (
            $product->rate_type !== 'duration'
            && (float) ($product->fresh()?->stock ?? 0) < $this->quantityInCart((int) $product->id) + 1
        ) {

            Notification::make()
                ->title('Stok habis')
                ->body(
                    "Stok {$product->name} sudah habis."
                )
                ->danger()
                ->send();

            return;
        }

        $productId = (int) $product->id;

        /*
        |--------------------------------------------------------------------------
        | PRODUCT SUDAH ADA DI CART
        |--------------------------------------------------------------------------
        */

        if (isset($this->cart[$productId])) {

            $currentQuantity =
                (float) $this->cart[$productId]['quantity'];

            if (
                $currentQuantity + 1 >
                (float) $product->stock
            ) {

                Notification::make()
                    ->title('Stok tidak mencukupi')
                    ->body(
                        "Stok {$product->name} tersedia ".
                        (int) $product->stock
                    )
                    ->warning()
                    ->send();

                return;
            }

            $this->cart[$productId]['quantity'] =
                $currentQuantity + 1;

            $this->recalculateCartItem($productId);
            $this->dispatch('cart-updated');

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | PRODUCT BARU
        |--------------------------------------------------------------------------
        */

        $sellingPrice =
            (float) $product->selling_price;

        $isDuration = $product->rate_type === 'duration';

        $this->cart[$productId] = [

            'product_id' => $productId,

            'product_name' => $product->name,

            'sku' => $product->sku,

            'unit_price' => $sellingPrice,

            'quantity' => 1,

            'subtotal' => $sellingPrice,

            'total' => $sellingPrice,

            'is_duration' => $isDuration,

            'rate_type' => $product->rate_type,

            'rate' => (float) $product->rate,

        ];
        $this->dispatch('cart-updated');
    }

    /*
    |--------------------------------------------------------------------------
    | REMOVE CART
    |--------------------------------------------------------------------------
    */

    public function removeFromCart(int|string $productId): void
    {
        unset($this->cart[$productId]);
    }

    /*
    |--------------------------------------------------------------------------
    | INCREMENT QUANTITY
    |--------------------------------------------------------------------------
    */

    public function incrementQuantity(int|string $productId): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        $this->cart[$productId]['quantity']++;

        if ($shortage = $this->cartStockShortage((int) Filament::getTenant()?->id)) {
            $this->cart[$productId]['quantity']--;
            Notification::make()->title('Stok tidak cukup')->body($shortage)->danger()->send();

            return;
        }

        $this->recalculateCartItem($productId);
    }

    /*
    |--------------------------------------------------------------------------
    | DECREMENT QUANTITY
    |--------------------------------------------------------------------------
    */

    public function decrementQuantity(int|string $productId): void
    {
        if (isset($this->cart[$productId])) {
            if ($this->cart[$productId]['quantity'] > 1) {
                $this->cart[$productId]['quantity']--;
                $this->recalculateCartItem($productId);
            } else {
                $this->removeFromCart($productId);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CLEAR CART
    |--------------------------------------------------------------------------
    */

    public function clearCart(): void
    {
        $this->cart = [];

        $this->showCheckout = false;

        $this->paidAmount = 0;

        $this->paymentMethod = 'cash';

        $this->customerId = null;

        $this->paymentNotes = '';

        $this->resetDiscountState();
    }

    /*
    |--------------------------------------------------------------------------
    | DISKON & VOUCHER
    |--------------------------------------------------------------------------
    */

    public function applyVoucher(): void
    {
        $code = strtoupper(trim($this->voucherCode));

        if ($code === '') {
            $this->voucherMessage = 'Masukkan kode voucher';

            return;
        }

        $this->appliedVoucher = $code;
        $error = $this->pricing()['voucher_error'];

        if ($error) {
            $this->appliedVoucher = null;
            $this->voucherMessage = $error;

            return;
        }

        $this->voucherCode = '';
        $this->voucherMessage = null;
    }

    public function removeVoucher(): void
    {
        $this->appliedVoucher = null;
        $this->voucherMessage = null;
    }

    protected function resetDiscountState(): void
    {
        $this->manualDiscount = 0;
        $this->manualDiscountType = 'amount';
        $this->voucherCode = '';
        $this->appliedVoucher = null;
        $this->voucherMessage = null;
    }

    /*
    |--------------------------------------------------------------------------
    | LAYAR PELANGGAN
    |--------------------------------------------------------------------------
    */

    /**
     * Tautan layar pelanggan bertoken untuk kasir ini; token dibuat sekali per toko.
     */
    public function customerDisplayUrl(): ?string
    {
        $tenant = Filament::getTenant();

        if (! $tenant || ! Plan::allows($tenant, 'customer_display')) {
            return null;
        }

        $setting = TenantSetting::getOrCreateForTenant((int) $tenant->getKey());

        if (blank($setting->customer_display_token)) {
            $setting->update(['customer_display_token' => Str::random(40)]);
        }

        return route('customer.display', ['tenant' => $tenant->getRouteKey(), 'token' => $setting->customer_display_token, 'user' => Auth::id()]);
    }

    /**
     * Cuplikan keranjang untuk layar pelanggan; ditulis ke cache tiap request POS, dibaca layar lewat polling.
     *
     * @return array<string, mixed>
     */
    protected function customerDisplaySnapshot(): array
    {
        $pricing = $this->pricing();
        $items = [];

        foreach ($this->cart as $key => $item) {
            $items[] = [
                'product_id' => (int) $item['product_id'],
                'name' => (string) $item['product_name'],
                'quantity' => (float) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
                'total' => (float) $item['total'] - (float) ($pricing['lines'][$key]['discount'] ?? 0),
                'promo' => $pricing['lines'][$key]['promotion_name'] ?? null,
                'modifiers' => array_values(array_column($item['modifiers'] ?? [], 'name')),
            ];
        }

        $status = match (true) {
            $this->qrisTransactionId !== null => 'qris',
            $items !== [] => 'cart',
            $this->lastPaidDisplay !== [] && time() - (int) $this->lastPaidDisplay['at'] < 15 => 'paid',
            default => 'idle',
        };

        return [
            'status' => $status,
            'items' => $items,
            'gross' => (float) $pricing['gross'],
            'discount' => (float) $pricing['discount'],
            'discount_label' => $pricing['order']['label'],
            'tax' => (float) $this->taxAmount,
            'fee' => $this->paywuzFeeByMerchant ? 0.0 : (float) $this->paywuzFee,
            'total' => (float) $this->total,
            'qr' => $status === 'qris' ? $this->qrisCodeUrl : null,
            'paid' => $this->lastPaidDisplay,
            'at' => time(),
        ];
    }

    public function dehydrate(): void
    {
        $tenant = Filament::getTenant();

        if ($tenant && Auth::id()) {
            Cache::put('customer-display:'.$tenant->getKey().':'.Auth::id(), $this->customerDisplaySnapshot(), now()->addMinutes(30));
        }
    }

    protected function promotionEngine(): PromotionEngine
    {
        $tenant = Filament::getTenant();
        $customerId = $this->customerId ? (int) $this->customerId : null;

        if ($this->promotionEngine === null || $this->promotionEngineCustomerId !== $customerId) {
            $customer = $customerId ? Customer::query()->where('tenant_id', $tenant->getKey())->whereKey($customerId)->first() : null;
            $this->promotionEngine = new PromotionEngine($tenant, $customer);
            $this->promotionEngineCustomerId = $customerId;
        }

        return $this->promotionEngine;
    }

    /**
     * Diskon promo, voucher, member, dan manual untuk keranjang saat ini; dihitung ulang hanya saat inputnya berubah.
     *
     * @return array<string, mixed>
     */
    public function pricing(): array
    {
        $key = md5(serialize([$this->cart, $this->customerId, $this->appliedVoucher, $this->manualDiscount, $this->manualDiscountType]));

        if ($this->pricingMemo !== null && $this->pricingMemoKey === $key) {
            return $this->pricingMemo;
        }

        $this->pricingMemoKey = $key;

        return $this->pricingMemo = $this->promotionEngine()->apply(
            $this->cart,
            $this->appliedVoucher,
            max(0.0, (float) $this->manualDiscount),
            $this->manualDiscountType === 'percent'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | OPEN CHECKOUT
    |--------------------------------------------------------------------------
    */

    public function openCheckout(): void
    {
        if (empty($this->cart)) {

            Notification::make()
                ->title('Keranjang kosong')
                ->warning()
                ->send();

            return;
        }

        $this->showCheckout = true;

        /*
        |--------------------------------------------------------------------------
        | DEFAULT CASH = TOTAL
        |--------------------------------------------------------------------------
        */

        if ($this->paymentMethod === 'cash') {

            $this->paidAmount =
                $this->total;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | OPEN CHECKOUT FOR TAKE AWAY
    |--------------------------------------------------------------------------
    |
    | Take Away orders go to Kitchen first before completion
    |
    */

    public function openCheckoutForTakeAway(): void
    {
        if (empty($this->cart)) {

            Notification::make()
                ->title('Keranjang kosong')
                ->warning()
                ->send();

            return;
        }

        $this->showCheckout = true;

        // Set flag for Take Away
        $this->activeTableId = 'takeaway';

        if ($this->paymentMethod === 'cash') {
            $this->paidAmount = $this->total;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CLOSE CHECKOUT
    |--------------------------------------------------------------------------
    */

    public function closeCheckout(): void
    {
        $this->showCheckout = false;
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT METHOD UPDATED
    |--------------------------------------------------------------------------
    */

    public function updatedPaymentMethod(): void
    {
        // Ganti metode: transaksi gateway yang masih menunggu dibatalkan (dihapus) agar tidak jadi sale yatim
        if ($this->paymentMethod !== 'qris') {
            $this->currentQrisSale ? $this->cancelQrisPayment() : $this->resetQrisState();
        }

        if ($this->paymentMethod !== 'va') {
            $this->currentVaSale ? $this->cancelVaPayment() : $this->resetVaState();
        }

        if (
            $this->paymentMethod !== 'cash'
        ) {

            $this->paidAmount =
                $this->total;

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | CASH KEMBALI KE 0
        |--------------------------------------------------------------------------
        */

        $this->paidAmount = 0;
    }

    /*
    |--------------------------------------------------------------------------
    | PROCESS PAYMENT
    |--------------------------------------------------------------------------
    */

    public function processPayment(): void
    {
        /*
        |--------------------------------------------------------------------------
        | CART CHECK
        |--------------------------------------------------------------------------
        */

        if (empty($this->cart)) {

            Notification::make()
                ->title('Keranjang kosong')
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | TENANT CHECK
        |--------------------------------------------------------------------------
        */

        $tenant = Filament::getTenant();

        if (! $tenant) {

            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | AMBIL TENANT ID SEBAGAI INTEGER
        |--------------------------------------------------------------------------
        |
        | Ini menghindari problem Intelephense:
        | Undefined method 'id'
        |
        */

        $tenantId =
            (int) $tenant->getKey();

        /*
        |--------------------------------------------------------------------------
        | PAYMENT CALCULATION
        |--------------------------------------------------------------------------
        */

        $pricing = $this->pricing();

        if ($this->appliedVoucher && $pricing['voucher_error']) {
            Notification::make()
                ->title('Voucher tidak bisa dipakai')
                ->body($pricing['voucher_error'])
                ->danger()
                ->send();

            return;
        }

        $subtotal =
            (float) $pricing['gross'];

        $taxAmount =
            (float) $this->taxAmount;

        $grandTotal =
            (float) $this->total;

        $paidAmount =
            (float) $this->paidAmount;

        /*
        |--------------------------------------------------------------------------
        | TOTAL CHECK
        |--------------------------------------------------------------------------
        */

        if ($grandTotal < 0) {

            Notification::make()
                ->title('Total transaksi tidak valid')
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | CASH PAYMENT CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $this->paymentMethod === 'cash'
            && $paidAmount < $grandTotal
        ) {

            Notification::make()
                ->title('Pembayaran kurang')
                ->body(
                    'Kurang Rp '.
                    number_format(
                        $grandTotal - $paidAmount,
                        0,
                        ',',
                        '.'
                    )
                )
                ->danger()
                ->send();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | NON CASH PAYMENT
        |--------------------------------------------------------------------------
        */

        if (
            $this->paymentMethod !== 'cash'
        ) {

            $paidAmount =
                $grandTotal;
        }

        /*
        |--------------------------------------------------------------------------
        | CHANGE
        |--------------------------------------------------------------------------
        */

        $changeAmount =
            max(
                0,
                $paidAmount - $grandTotal
            );

        try {

            /*
            |--------------------------------------------------------------------------
            | DATABASE TRANSACTION
            |--------------------------------------------------------------------------
            */

            $result = DB::transaction(
                function () use (
                    $tenantId,
                    $pricing,
                    $subtotal,
                    $taxAmount,
                    $grandTotal,
                    $paidAmount,
                    $changeAmount
                ) {

                    /*
                    |--------------------------------------------------------------------------
                    | LOCK PRODUCTS
                    |--------------------------------------------------------------------------
                    */

                    if ($this->isBulkCounterMode && ! empty($this->bulkCounterSaleIds)) {
                        // Kunci pesanan kasir yang dilebur; kalau isinya berubah sejak dimuat (pelanggan menambah item), hentikan.
                        $counterSales = Sale::whereIn('id', $this->bulkCounterSaleIds)
                            ->where('tenant_id', $tenantId)
                            ->where('payment_method', 'counter')
                            ->lockForUpdate()
                            ->with(['items.product', 'items.modifiers'])
                            ->get();
                        $freshCart = $this->cartFromSales($counterSales);

                        if (count($freshCart) !== count($this->cart) || round((float) collect($freshCart)->sum('total'), 2) !== round((float) $pricing['gross'], 2)) {
                            throw new \Exception('Pesanan meja ini berubah sejak dimuat (pelanggan menambah item). Muat ulang halaman lalu bayar lagi.');
                        }
                    }

                    $products = [];
                    $needed = [];
                    $locked = [];

                    foreach ($this->cart as $cartKey => $item) {
                        $productId = (int) $item['product_id'];

                        $product = $locked[$productId] ??= Product::query()
                            ->where('id', $productId)
                            ->where('tenant_id', $tenantId)
                            ->lockForUpdate()
                            ->first();

                        if (! $product) {
                            throw new \Exception("Produk {$item['product_name']} tidak ditemukan.");
                        }

                        if (! (bool) $product->is_active) {
                            throw new \Exception("Produk {$product->name} sudah tidak aktif.");
                        }

                        $quantity = (float) $item['quantity'];

                        if ($quantity <= 0) {
                            throw new \Exception("Jumlah produk {$product->name} tidak valid.");
                        }

                        // Satu entri per baris keranjang: varian catatan/modifier tidak saling menimpa
                        $products[$cartKey] = ['product' => $product, 'quantity' => $quantity];
                        $needed[$productId] = ($needed[$productId] ?? 0) + $quantity;
                    }

                    // Stok dicek terhadap total per produk, bukan per baris
                    foreach ($needed as $productId => $quantity) {
                        $product = $locked[$productId];

                        if ($product->rate_type !== 'duration' && (float) $product->stock < $quantity) {
                            throw new \Exception("Stok {$product->name} tidak mencukupi. Stok tersedia: ".(int) $product->stock.'.');
                        }
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | INVOICE NUMBER
                    |--------------------------------------------------------------------------
                    */

                    // Check if this is a table checkout (updating existing bill)
                    $isTableCheckout = $this->currentBillId !== null;
                    $existingBill = null;
                    $table = null;

                    if ($isTableCheckout) {
                        $existingBill = $this->lockedOpenBill($tenantId);
                        if ($existingBill && $existingBill->table_id) {
                            $table = Table::where('id', $existingBill->table_id)->first();
                        }
                    }

                    // Bayar di kasir: pesanan pelanggan tertua dipakai sebagai tagihan dan diperbarui di tempat,
                    // supaya kartu dapur (waktu masuk, tanda siap) tidak hilang; pesanan tambahan dilebur lalu dihapus.
                    $mergedCounterSales = collect();
                    if ($this->isBulkCounterMode && ! empty($this->bulkCounterSaleIds) && $counterSales->isNotEmpty()) {
                        $counterSales = $counterSales->sortBy('id')->values();
                        $existingBill = $counterSales->first();
                        $mergedCounterSales = $counterSales->slice(1);
                        $isTableCheckout = true;
                    }

                    $customerId = null;
                    if ($this->customerId) {
                        $customerId = Customer::query()->where('tenant_id', $tenantId)->whereKey($this->customerId)->value('id');

                        if (! $customerId) {
                            throw new \Exception('Customer tidak ditemukan.');
                        }
                    }

                    $invoiceNumber =
                        $this->generateInvoiceNumber(
                            $tenantId
                        );

                    // Kunci dan cek ulang promo/voucher yang dipakai (kuota, jadwal) sebelum tagihan ditulis
                    $this->promotionEngine()->claim($pricing, $isTableCheckout && $existingBill ? (int) $existingBill->id : null);

                    /*
                    |--------------------------------------------------------------------------
                    | CREATE OR UPDATE SALE
                    |--------------------------------------------------------------------------
                    */

                    if ($isTableCheckout && $existingBill) {
                        // Update existing bill to completed
                        $existingBill->update([
                            'customer_id' => $customerId ?? $existingBill->customer_id,
                            'customer_name' => $this->customerNameValue() ?? $existingBill->customer_name,
                            'subtotal' => $subtotal,
                            'discount' => $pricing['discount'],
                            'promotion_id' => $pricing['promotion_id'],
                            'voucher_code' => $pricing['voucher_code'],
                            'tax' => $taxAmount,
                            'grand_total' => $grandTotal,
                            'status' => 'completed',
                            'payment_status' => 'paid',
                            'paid_at' => now(),
                            'payment_method' => $this->paymentMethod,
                            'paid_amount' => $paidAmount,
                            'change_amount' => $changeAmount,
                            'notes' => $this->paymentNotes ?: null,
                        ]);

                        $this->closePaidNamedBill($existingBill);

                        // Update table to available
                        if ($table) {
                            $table->update(['status' => 'available']);
                        }

                        $sale = $existingBill;
                    } else {
                        $table_id = $this->selectedTable?->id;

                        // In bulk counter mode, always use activeTableId for table_id
                        // This ensures orders paid at counter retain their table association
                        // (e.g., QR meja orders should show as "Meja 1", not "Takeaway")
                        if ($this->isBulkCounterMode && ! empty($this->activeTableId)) {
                            $table_id = $this->activeTableId;
                        }

                        $sale =
                            Sale::create([

                                'tenant_id' => $tenantId,

                                'table_id' => $table_id,

                                'customer_id' => $customerId,

                                'customer_name' => $this->customerNameValue(),

                                'reservation_id' => $this->reservationId,

                                'user_id' => Auth::id(),

                                'invoice_number' => $invoiceNumber,

                                'status' => 'completed',

                                'payment_status' => 'paid',

                                'paid_at' => now(),

                                'source' => 'pos',

                                'payment_method' => $this->paymentMethod,

                                'subtotal' => $subtotal,

                                'discount' => $pricing['discount'],

                                'promotion_id' => $pricing['promotion_id'],

                                'voucher_code' => $pricing['voucher_code'],

                                'tax' => $taxAmount,

                                'grand_total' => $grandTotal,

                                'paid_amount' => $paidAmount,

                                'change_amount' => $changeAmount,

                                'notes' => $this->paymentNotes
                                        ?: null,

                            ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | SALE ITEMS
                    |--------------------------------------------------------------------------
                    */

                    // Bill meja: item lama diganti seluruhnya dengan isi keranjang, sekali sebelum loop.
                    if ($isTableCheckout && $existingBill) {
                        SaleItem::where('sale_id', $existingBill->id)->delete();
                    }

                    foreach (
                        $this->cart as $cartKey => $item
                    ) {

                        if (! isset($products[$cartKey])) {

                            throw new \Exception(
                                'Produk dalam keranjang tidak valid.'
                            );
                        }

                        $productData =
                            $products[$cartKey];

                        $product =
                            $productData['product'];

                        $quantity =
                            (float)
                            $productData['quantity'];

                        $unitPrice =
                            (float)
                            $item['unit_price'];

                        if ($unitPrice < 0) {

                            throw new \Exception(
                                "Harga produk {$product->name} tidak valid."
                            );
                        }

                        $subtotal =
                            $unitPrice *
                            $quantity;

                        $this->storeCartLine($sale, $item, (float) ($pricing['lines'][$cartKey]['discount'] ?? 0));
                    }

                    // Stok produk dan bahan: satu jalur dengan QRIS/VA/QR meja, idempoten lewat stock_deducted_at
                    $sale->deductStock();

                    /*
                    |--------------------------------------------------------------------------
                    | PAYMENT
                    |--------------------------------------------------------------------------
                    */

                    Payment::create([

                        'sale_id' => $sale->id,

                        'method' => $this->paymentMethod,

                        'amount' => $paidAmount,

                        'reference' => null,

                        'paid_at' => now(),

                        'notes' => $this->paymentNotes
                                ?: null,

                    ]);

                    $pointsEarned = $sale->awardLoyalty();

                    foreach ($mergedCounterSales as $counterSale) {
                        $counterSale->items()->delete();
                        $counterSale->delete();
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | RETURN TRANSACTION RESULT
                    |--------------------------------------------------------------------------
                    */

                    return [

                        'sale' => $sale,

                        'pointsEarned' => $pointsEarned,

                    ];
                }
            );

            /*
            |--------------------------------------------------------------------------
            | RESULT
            |--------------------------------------------------------------------------
            */

            /** @var Sale $sale */
            $sale =
                $result['sale'];

            $pointsEarned =
                (int)
                $result['pointsEarned'];

            /*
            |--------------------------------------------------------------------------
            | RECEIPT URL
            |--------------------------------------------------------------------------
            */

            $receiptUrl =
                route(
                    'receipt.show',
                    [
                        'tenant' => $tenant->getRouteKey(),

                        'sale' => $sale->getRouteKey(),
                    ]
                )
                .'?size=80mm';

            /*
            |--------------------------------------------------------------------------
            | RESET POS
            |--------------------------------------------------------------------------
            */

            $this->cart = [];

            $this->search = '';

            $this->showCheckout = false;

            $this->paymentMethod = 'cash';

            $this->paidAmount = 0;

            $this->customerId = null;
            $this->customerName = null;

            $this->paymentNotes = '';
            $this->resetDiscountState();

            // Reset table state
            $this->tableId = null;

            $this->activeTableId = null;

            $this->currentBillId = null;

            $this->dispatch('focus-search');

            /*
            |--------------------------------------------------------------------------
            | PAYMENT SUCCESS EVENT
            |--------------------------------------------------------------------------
            |
            | Event ini ditangkap oleh Alpine di Blade:
            |
            | x-on:payment-success.window
            |
            */

            $this->lastPaidDisplay = ['invoice' => $sale->invoice_number, 'total' => $grandTotal, 'paid' => $paidAmount, 'change' => $changeAmount, 'method' => (string) $sale->payment_method, 'points' => $pointsEarned, 'at' => time()];

            $this->dispatch(
                'payment-success',

                invoice: $sale->invoice_number,

                total: $grandTotal,

                change: $changeAmount,

                receiptUrl: $receiptUrl,

                pointsEarned: $pointsEarned,
                receipt: $this->receiptPayload($sale),
                paymentMethod: (string) $sale->payment_method
            );

            /*
            |--------------------------------------------------------------------------
            | CLEANUP BULK COUNTER ORDERS
            |--------------------------------------------------------------------------
            */

            $this->isBulkCounterMode = false;
            $this->bulkCounterSaleIds = [];

        } catch (Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | TRANSACTION ERROR
            |--------------------------------------------------------------------------
            */

            Notification::make()
                ->title('Transaksi gagal')
                ->body(
                    $e->getMessage()
                )
                ->danger()
                ->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GENERATE INVOICE NUMBER
    |--------------------------------------------------------------------------
    */

    protected function generateInvoiceNumber(
        int $tenantId
    ): string {

        $prefix =
            'INV-'.
            now()->format('Ymd').
            '-';

        // Use SELECT FOR UPDATE to lock rows for invoice number generation
        // MUST be called inside the same DB transaction as Sale::create()
        $allInvoices = Sale::query()
            ->where('tenant_id', $tenantId)
            ->where('invoice_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->pluck('invoice_number');

        $number = $allInvoices
            ->map(fn (string $invoiceNumber) => (int) explode('-', substr($invoiceNumber, strlen($prefix)))[0])
            ->max() ?? 0;

        $newNumber = $number + 1;

        // Format: INV-YYYYMMDD-XXXX-XXXXXX; sufiks mikrodetik mencegah tabrakan di detik yang sama
        $timestampSuffix = substr(now()->format('Hisu'), -6);

        return $prefix.str_pad((string) $newNumber, 4, '0', STR_PAD_LEFT).'-'.$timestampSuffix;
    }

    /*
    |--------------------------------------------------------------------------
    | RECALCULATE CART ITEM
    |--------------------------------------------------------------------------
    */

    protected function recalculateCartItem(int|string $productId): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        $quantity = (float) $this->cart[$productId]['quantity'];
        $unitPrice = (float) $this->cart[$productId]['unit_price'];
        $subtotal = $quantity * $unitPrice;

        $this->cart[$productId]['subtotal'] = $subtotal;
        $this->cart[$productId]['total'] = $subtotal;
    }

    /*
    |--------------------------------------------------------------------------
    | SUBTOTAL
    |--------------------------------------------------------------------------
    */

    /**
     * Nilai keranjang setelah semua diskon (masih termasuk PPN); PPN, biaya QRIS, dan total dihitung dari sini.
     */
    public function getSubtotalProperty(): float
    {
        return (float) $this->pricing()['net'];
    }

    /*
    |--------------------------------------------------------------------------
    | CART COUNT
    |--------------------------------------------------------------------------
    */

    public function getCartCountProperty(): int
    {
        return (int)
            collect($this->cart)
                ->sum(
                    function ($item) {

                        return (float)
                        (
                            $item['quantity']
                            ?? 0
                        );
                    }
                );
    }

    /*
    |--------------------------------------------------------------------------
    | DURATION PRODUCTS (Hour Rate)
    |--------------------------------------------------------------------------
    */

    public function getCartHasDurationProductsProperty(): bool
    {
        foreach ($this->cart as $item) {
            if (isset($item['is_duration']) && $item['is_duration']) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | TAX RATE
    |--------------------------------------------------------------------------
    */

    /**
     * Sumber PPN tunggal: tenant_settings (diedit di Pengaturan Toko), sama dengan alur pesan pelanggan.
     */
    public function getTenantSettingProperty(): ?TenantSetting
    {
        $tenantId = Filament::getTenant()?->id;

        return $tenantId ? TenantSetting::where('tenant_id', $tenantId)->first() : null;
    }

    public function getTaxRateProperty(): float
    {
        return (float) ($this->tenantSetting?->tax_rate ?? 0);
    }

    public function getShowTaxProperty(): bool
    {
        return (bool) ($this->tenantSetting?->show_tax ?? false);
    }

    /*
    |--------------------------------------------------------------------------
    | TAX AMOUNT
    |--------------------------------------------------------------------------
    */

    public function getTaxAmountProperty(): float
    {
        // Harga sudah termasuk PPN, hitung backwards
        // PPN = Total × (rate / (100 + rate))
        // Contoh: 111.000 × 11/111 = 11.000
        if (! $this->showTax || $this->subtotal <= 0) {
            return 0;
        }

        $rate = $this->taxRate;
        $divisor = 100 + $rate;

        return round($this->subtotal * ($rate / $divisor), 2);
    }

    /*
    |--------------------------------------------------------------------------
    | PAYWUZ FEE
    |--------------------------------------------------------------------------
    */

    public function getPaywuzFeeProperty(): float
    {
        if ($this->paymentMethod !== 'qris') {
            return 0;
        }

        $tenantId = Filament::getTenant()?->id;
        if (! $tenantId) {
            return 0;
        }

        $paywuz = new PaywuzService($tenantId);
        if (! $paywuz->isConfigured()) {
            return 0;
        }

        $feeCalc = $paywuz->calculateQrisFee($this->subtotal);

        return $feeCalc['fee'];
    }

    public function getPaywuzFeeByMerchantProperty(): bool
    {
        $tenantId = Filament::getTenant()?->id;
        if (! $tenantId) {
            return false;
        }

        $paywuz = new PaywuzService($tenantId);

        return $paywuz->isFeeByMerchant();
    }

    /*
    |--------------------------------------------------------------------------
    | TOTAL (Include Tax - Harga Sudah Termasuk)
    |--------------------------------------------------------------------------
    */

    public function getTotalProperty(): float
    {
        // Total = Subtotal + Paywuz fee (if customer bears the fee)
        if ($this->paywuzFeeByMerchant) {
            return $this->subtotal; // Merchant bears the fee
        }

        return $this->subtotal + $this->paywuzFee;
    }

    /*
    |--------------------------------------------------------------------------
    | SUBTOTAL BEFORE TAX (Harga Sebelum PPN)
    |--------------------------------------------------------------------------
    */

    public function getSubtotalBeforeTaxProperty(): float
    {
        // Subtotal sebelum PPN = Total - PPN
        return round($this->subtotal - $this->taxAmount, 2);
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE AMOUNT
    |--------------------------------------------------------------------------
    */

    public function getChangeAmountProperty(): float
    {
        $paid =
            (float)
            $this->paidAmount;

        $total =
            (float)
            $this->total;

        return max(
            0,
            $paid - $total
        );
    }

    /*
    |--------------------------------------------------------------------------
    | REMAINING PAYMENT
    |--------------------------------------------------------------------------
    */

    public function getRemainingPaymentProperty(): float
    {
        $paid =
            (float)
            $this->paidAmount;

        $total =
            (float)
            $this->total;

        return max(
            0,
            $total - $paid
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PRODUCTS
    |--------------------------------------------------------------------------
    */

    public function getProductsProperty(): Collection
    {
        $tenant =
            Filament::getTenant();

        if (! $tenant) {
            return collect();
        }

        $tenantId =
            (int)
            $tenant->getKey();

        return Product::query()
            ->where(
                'tenant_id',
                $tenantId
            )
            ->where(
                'is_active',
                true
            )
            ->when(
                $this->selectedCategoryId,
                fn ($query) => $query->where('category_id', $this->selectedCategoryId)
            )
            ->when(
                filled($this->search),
                function ($query) {

                    $search =
                        trim(
                            $this->search
                        );

                    $query->where(
                        function ($query) use ($search) {

                            $query
                                ->where(
                                    'name',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'sku',
                                    'like',
                                    "%{$search}%"
                                )
                                ->orWhere(
                                    'barcode',
                                    'like',
                                    "%{$search}%"
                                );
                        }
                    );
                }
            )
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | CATEGORIES
    |--------------------------------------------------------------------------
    */

    public function getCategoriesProperty(): Collection
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return collect();
        }

        return Category::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | OPEN ADD CUSTOMER
    |--------------------------------------------------------------------------
    */

    public function openAddCustomer(): void
    {
        $this->showAddCustomer = true;
        $this->newCustomerName = '';
        $this->newCustomerEmail = '';
        $this->newCustomerPhone = '';
    }

    /*
    |--------------------------------------------------------------------------
    | CLOSE ADD CUSTOMER
    |--------------------------------------------------------------------------
    */

    public function closeAddCustomer(): void
    {
        $this->showAddCustomer = false;
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE CUSTOMER
    |--------------------------------------------------------------------------
    */

    public function saveCustomer(): void
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        if (empty(trim($this->newCustomerName))) {
            Notification::make()
                ->title('Nama customer wajib diisi')
                ->danger()
                ->send();

            return;
        }

        if (empty(trim($this->newCustomerPhone))) {
            Notification::make()
                ->title('Nomor telepon wajib diisi')
                ->danger()
                ->send();

            return;
        }

        $tenantId = (int) $tenant->getKey();

        $customer = Customer::create([
            'tenant_id' => $tenantId,
            'name' => trim($this->newCustomerName),
            'email' => ! empty(trim($this->newCustomerEmail)) ? trim($this->newCustomerEmail) : null,
            'phone' => trim($this->newCustomerPhone),
            'is_active' => true,
            'is_member' => false,
        ]);

        $this->customerId = (int) $customer->id;
        $this->showAddCustomer = false;

        Notification::make()
            ->title('Customer berhasil ditambahkan')
            ->success()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | CUSTOMERS
    |--------------------------------------------------------------------------
    */

    public function getCustomersProperty(): Collection
    {
        $tenant =
            Filament::getTenant();

        if (! $tenant) {
            return collect();
        }

        $tenantId =
            (int)
            $tenant->getKey();

        $query = Customer::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true);

        if (! empty(trim($this->customerSearch))) {
            $search = trim($this->customerSearch);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('name')->limit(50)->get();
    }

    /*
    |--------------------------------------------------------------------------
    | TABLES
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | AVAILABLE TABLES
    |--------------------------------------------------------------------------
    */

    public function getAvailableTablesProperty(): Collection
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return collect();
        }

        $tenantId = (int) $tenant->getKey();

        // Tables are available if: status='available' AND NO active orders
        // Active orders = pending/open/completed with closed_at=null
        $tableIdsWithActiveOrders = Sale::where('tenant_id', $tenantId)
            ->whereNotNull('table_id')
            ->whereNull('closed_at')
            ->whereNotIn('status', ['cancelled'])
            ->pluck('table_id')
            ->unique()
            ->toArray();

        return Table::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('status', 'available')
            ->whereNotIn('id', $tableIdsWithActiveOrders)
            ->orderBy('name')
            ->get();
    }

    public function getTablesProperty(): Collection
    {
        // Alias untuk activeTables - meja yang sedang digunakan
        return $this->activeTables;
    }

    public function getActiveTablesProperty(): Collection
    {
        $tenant = Filament::getTenant();

        if (! $tenant) {
            return collect();
        }

        $tenantId = (int) $tenant->getKey();

        // Tables are active if: HAS active orders (pending/open/completed with closed_at=null)
        $tableIdsWithActiveOrders = Sale::where('tenant_id', $tenantId)
            ->whereNotNull('table_id')
            ->whereNull('closed_at')
            ->whereNotIn('status', ['cancelled'])
            ->pluck('table_id')
            ->unique()
            ->toArray();

        return Table::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereIn('id', $tableIdsWithActiveOrders)
            ->with(['sales' => function ($query) {
                $query->whereNull('closed_at')
                    ->whereNotIn('status', ['cancelled'])
                    ->orderByDesc('created_at');
            }])
            ->orderBy('name')
            ->get();
    }

    public function getSelectedTableProperty(): ?Table
    {
        if (! $this->tableId) {
            return null;
        }

        $tenant = Filament::getTenant();

        if (! $tenant) {
            return null;
        }

        return Table::query()
            ->where('tenant_id', $tenant->id)
            ->where('id', $this->tableId)
            ->first();
    }

    /*
    |--------------------------------------------------------------------------
    | SELECT TABLE
    |--------------------------------------------------------------------------
    */

    public function selectTable(?int $tableId): void
    {
        $this->tableId = $tableId;

        if (! $tableId || $tableId === 'takeaway') {
            $this->currentBillId = null;
            $this->activeTableId = null;
            $this->cart = [];

            return;
        }

        $tenant = Filament::getTenant();

        if (! $tenant) {
            return;
        }

        // Lock table row first to prevent race conditions
        $table = Table::where('id', $tableId)
            ->lockForUpdate()
            ->first();

        if (! $table || $table->tenant_id !== $tenant->id) {
            return;
        }

        // Check for active reservation
        $reservation = Reservation::where('table_id', $tableId)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('reservation_date', $tenant->now()->toDateString())
            ->first();

        $this->reservationId = $reservation?->id;

        // Bill yang belum dibayar: open/pending dan belum lunas (bayar lewat QR membuat sale lunas tanpa menutup meja)
        $pendingOrders = Sale::query()
            ->where('table_id', $tableId)
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', ['open', 'pending'])
            ->where(fn ($q) => $q->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid'))
            ->whereNull('closed_at')
            ->lockForUpdate()
            ->with(['items.product', 'items.modifiers'])
            ->get();

        if ($pendingOrders->isNotEmpty()) {
            $this->activeTableId = $tableId;
            $this->currentBillId = $pendingOrders->first()->id;
            $this->cart = $this->cartFromSales($pendingOrders);

            return;
        }

        // Sudah lunas tapi meja belum ditutup: tampilkan saja, tidak bisa ditagih lagi
        $paidOrders = Sale::query()
            ->where('table_id', $tableId)
            ->where('tenant_id', $tenant->id)
            ->where(fn ($q) => $q->where('status', 'completed')->orWhere('payment_status', 'paid'))
            ->whereNull('closed_at')
            ->with(['items.product', 'items.modifiers'])
            ->get();

        if ($paidOrders->isNotEmpty()) {
            $this->activeTableId = $tableId;
            $this->currentBillId = null;
            $this->cart = [];

            Notification::make()
                ->title('Pesanan sudah dibayar')
                ->body('Pesanan di meja ini sudah lunas.')
                ->info()
                ->send();

            return;
        }

        $this->currentBillId = null;
        $this->activeTableId = null;
        $this->cart = [];
    }

    /**
     * Bill atas nama selesai begitu dibayar; bill meja baru ditutup lewat Tutup Meja di halaman Meja.
     * Sale takeaway langsung (bukan bill) tidak disentuh: papan dapur masih perlu tiketnya.
     */
    protected function closePaidNamedBill(Sale $sale): void
    {
        if ($this->currentBillId !== null && $sale->table_id === null) {
            $sale->update(['closed_at' => now()]);
        }
    }

    /**
     * Isi keranjang dari item sale tersimpan: satu baris per item, catatan dan modifier ikut, harga baris = harga dasar + modifier.
     *
     * @param  Collection<int, Sale>  $sales
     * @return array<string, array<string, mixed>>
     */
    protected function cartFromSales(Collection $sales): array
    {
        $cart = [];

        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $modifiers = $item->modifiers
                    ->map(fn ($m) => ['id' => $m->product_modifier_id, 'name' => $m->modifier_name, 'price' => (float) $m->price])
                    ->all();
                $unitPrice = (float) $item->unit_price + (float) array_sum(array_column($modifiers, 'price'));
                $quantity = (float) $item->quantity;

                $cart[$item->product_id.'_'.$item->id] = [
                    'product_id' => (int) $item->product_id,
                    'product_name' => $item->product_name ?? $item->product?->name ?? 'Item',
                    'sku' => $item->sku,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'subtotal' => $unitPrice * $quantity,
                    'total' => $unitPrice * $quantity,
                    'sale_item_id' => $item->id,
                    'sale_id' => $sale->id,
                    'is_duration' => $item->product?->rate_type === 'duration',
                    'rate_type' => $item->product?->rate_type ?? 'fixed',
                    'rate' => (float) ($item->product?->rate ?? 1),
                    'notes' => $item->notes,
                    'modifiers' => $modifiers,
                    'is_variant' => $modifiers !== [] || filled($item->notes),
                ];
            }
        }

        return $cart;
    }

    /**
     * Simpan satu baris keranjang: SaleItem dengan harga dasar, total baris termasuk modifier, plus baris modifier-nya.
     *
     * @param  array<string, mixed>  $line
     */
    protected function storeCartLine(Sale $sale, array $line, float $discount = 0.0): SaleItem
    {
        $modifiers = $line['modifiers'] ?? [];
        $modifierTotal = (float) array_sum(array_column($modifiers, 'price'));
        $quantity = (float) $line['quantity'];
        $lineTotal = (float) $line['unit_price'] * $quantity;
        $discount = round(max(0.0, min($discount, $lineTotal)), 2);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => (int) $line['product_id'],
            'product_name' => $line['product_name'],
            'sku' => $line['sku'] ?? null,
            'quantity' => $quantity,
            'unit_price' => (float) $line['unit_price'] - $modifierTotal,
            'discount' => $discount,
            'tax' => 0,
            'subtotal' => $lineTotal,
            'total' => $lineTotal - $discount,
            'notes' => $line['notes'] ?? null,
        ]);

        foreach ($modifiers as $modifier) {
            SaleItemModifier::create([
                'sale_item_id' => $saleItem->id,
                'product_modifier_id' => $modifier['id'],
                'modifier_name' => $modifier['name'],
                'price' => $modifier['price'] ?? 0,
            ]);
        }

        return $saleItem;
    }

    protected function quantityInCart(int $productId): float
    {
        return (float) collect($this->cart)->where('product_id', $productId)->sum('quantity');
    }

    /**
     * Pesan kekurangan stok untuk isi keranjang (dihitung per produk, lintas baris varian), atau null jika cukup.
     */
    protected function cartStockShortage(int $tenantId): ?string
    {
        $needed = [];
        foreach ($this->cart as $line) {
            $needed[(int) $line['product_id']] = ($needed[(int) $line['product_id']] ?? 0) + (float) $line['quantity'];
        }

        $products = Product::query()->where('tenant_id', $tenantId)->whereIn('id', array_keys($needed))->get();

        foreach ($products as $product) {
            if ($product->rate_type !== 'duration' && (float) $product->stock < $needed[$product->id]) {
                return "Stok {$product->name} tidak mencukupi. Stok tersedia: ".(int) $product->stock.'.';
            }
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD BILL TO CART
    |--------------------------------------------------------------------------
    */

    protected function loadBillToCart(Sale $sale): void
    {
        $this->cart = $this->cartFromSales(collect([$sale->load(['items.product', 'items.modifiers'])]));
        $this->customerId = $sale->customer_id;
        $this->customerName = $sale->customer_name;
    }

    protected function customerNameValue(): ?string
    {
        $name = trim((string) $this->customerName);

        return $name === '' ? null : mb_substr($name, 0, 100);
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE TO TABLE
    |--------------------------------------------------------------------------
    */

    public function saveToTable(): void
    {
        if (empty($this->cart)) {
            Notification::make()
                ->title('Keranjang kosong')
                ->warning()
                ->send();

            return;
        }

        // Handle Take Away - create order first (goes to Kitchen), then checkout
        if ($this->tableId === 'takeaway') {
            $this->openCheckoutForTakeAway();

            return;
        }

        $tenant = Filament::getTenant();

        if (! $tenant) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        $tenantId = (int) $tenant->getKey();

        // Tanpa meja: bill terbuka atas nama pembeli; kalau billnya sedang dibuka, item ditambahkan ke sana
        if (! $this->tableId) {
            if ($this->currentBillId) {
                $this->addItemsToExistingBill(Sale::where('tenant_id', $tenantId)->find($this->currentBillId));

                return;
            }

            if (! $this->customerId && $this->customerNameValue() === null) {
                Notification::make()
                    ->title('Pilih meja atau isi nama pembeli')
                    ->warning()
                    ->send();

                return;
            }

            $this->createNewBillForTable(null);

            return;
        }

        $table = Table::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $this->tableId)
            ->first();

        if (! $table) {
            Notification::make()
                ->title('Meja tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        // Check for unpaid cash bill
        $activeBill = $table->activeBill;

        if ($table->status === 'active' && $activeBill) {
            // Table has unpaid cash bill, add items to it
            $this->addItemsToExistingBill($activeBill);

            return;
        }

        // Create new bill (for new table or table with only paid orders)
        $this->createNewBillForTable($table);
    }

    /**
     * Bill terbuka tanpa meja (atas nama pembeli), supaya bisa dibuka lagi dari pemilih meja untuk ditambah atau dibayar.
     *
     * @return Collection<int, Sale>
     */
    public function getOpenNamedBillsProperty(): Collection
    {
        return Sale::query()
            ->where('tenant_id', (int) Filament::getTenant()?->getKey())
            ->whereNull('table_id')
            ->where('status', 'open')
            ->whereNull('closed_at')
            ->orderBy('created_at')
            ->get(['id', 'invoice_number', 'customer_name']);
    }

    /**
     * Pilihan "bill:ID" di pemilih meja memuat bill tanpa meja ke keranjang.
     */
    public function updatedTableId(?string $value): void
    {
        if (! str_starts_with((string) $value, 'bill:')) {
            return;
        }

        $this->tableId = null;
        $this->openNamedBill((int) substr($value, 5));
    }

    /**
     * Memuat bill atas nama (tanpa meja) ke keranjang: dari pemilih meja atau ?bill= dari halaman Meja.
     */
    protected function openNamedBill(int $saleId): void
    {
        $sale = Sale::query()
            ->where('tenant_id', (int) Filament::getTenant()?->getKey())
            ->whereNull('table_id')
            ->where('status', 'open')
            ->whereNull('closed_at')
            ->find($saleId);

        if (! $sale) {
            return;
        }

        $this->loadBillToCart($sale);
        $this->currentBillId = $sale->id;
        $this->activeTableId = 'bill';
    }

    /**
     * Checker dapur dicetak otomatis tiap bill disimpan, hanya item yang belum pernah dicetak: ke printer yang tersambung, atau popup cetak.
     */
    protected function dispatchChecker(Sale $sale): void
    {
        $sale = $sale->fresh(['items.modifiers', 'table', 'tenant', 'customer']);
        $items = $sale->unprintedKitchenItems();

        if ($items->isEmpty()) {
            return;
        }

        // shortcut: dianggap tercetak saat dikirim ke printer/popup, bukan saat printer mengonfirmasi; ubah kalau kasir sering menutup popup tanpa mencetak
        $sale->markKitchenPrinted();
        $lines32 = ReceiptText::kitchenLines($sale, 32, $items);
        $lines48 = ReceiptText::kitchenLines($sale, 48, $items);

        $this->dispatch(
            'bill-saved',
            checker: ['w32' => $lines32, 'w48' => $lines48],
            checkerHtml: [
                '58' => view('receipts.checker', ['size' => 58, 'lines' => $lines32, 'autoPrint' => false])->render(),
                '80' => view('receipts.checker', ['size' => 80, 'lines' => $lines48, 'autoPrint' => false])->render(),
            ],
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE NEW BILL FOR TABLE
    |--------------------------------------------------------------------------
    */

    protected function createNewBillForTable(?Table $table): void
    {
        $tenant = Filament::getTenant();
        $tenantId = (int) $tenant->getKey();

        DB::beginTransaction();

        try {
            // Calculate totals
            $subtotal = 0;
            foreach ($this->cart as $item) {
                $subtotal += (float) $item['subtotal'];
            }

            // Generate invoice number using locked method
            $invoiceNumber = $this->generateInvoiceNumber($tenantId);

            // Create sale
            $sale = Sale::create([
                'tenant_id' => $tenantId,
                'table_id' => $table?->id,
                'customer_id' => $this->customerId,
                'customer_name' => $this->customerNameValue(),
                'reservation_id' => $this->reservationId,
                'user_id' => auth()->id(),
                'invoice_number' => $invoiceNumber,
                'status' => 'open',
                'source' => 'pos',
                'started_at' => now(),
                'subtotal' => $subtotal,
                'discount' => 0,
                'tax' => 0,
                'grand_total' => $subtotal,
                'paid_amount' => 0,
                'change_amount' => 0,
            ]);

            foreach ($this->cart as $item) {
                $this->storeCartLine($sale, $item);
            }

            // Update table status
            $table?->update(['status' => 'active']);

            $this->dispatchChecker($sale);

            DB::commit();

            $this->currentBillId = $sale->id;
            $this->activeTableId = $table ? $this->tableId : 'bill';

            Notification::make()
                ->title($table ? 'Bill disimpan ke meja '.$table->name : 'Bill disimpan atas nama '.($this->customerNameValue() ?? 'pelanggan'))
                ->success()
                ->send();

        } catch (Throwable $e) {
            DB::rollBack();

            Notification::make()
                ->title('Gagal menyimpan bill')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ADD ITEMS TO EXISTING BILL
    |--------------------------------------------------------------------------
    */

    protected function addItemsToExistingBill(?Sale $sale): void
    {
        if (! $sale) {
            return;
        }

        DB::beginTransaction();

        try {
            // Lock the sale row to prevent race conditions
            $sale = Sale::where('id', $sale->id)->where('tenant_id', Filament::getTenant()?->id)->lockForUpdate()->first();

            if (! $sale) {
                DB::rollBack();

                return;
            }

            $newSubtotal = 0;

            // Lock sale items for update as well
            SaleItem::where('sale_id', $sale->id)->lockForUpdate()->delete();

            foreach ($this->cart as $item) {
                if ((float) $item['quantity'] > 0) {
                    $newSubtotal += (float) $this->storeCartLine($sale, $item)->total;
                }
            }

            // Update sale totals
            $sale->update([
                'subtotal' => $newSubtotal,
                'grand_total' => $newSubtotal,
            ]);

            $this->dispatchChecker($sale);

            DB::commit();

            // Reload cart from DB to get fresh sale_item_ids
            $this->loadBillToCart($sale->fresh());

            Notification::make()
                ->title('Bill disimpan')
                ->success()
                ->send();

        } catch (Throwable $e) {
            DB::rollBack();

            Notification::make()
                ->title('Gagal menyimpan bill')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RESERVATION
    |--------------------------------------------------------------------------
    */

    public function getReservationProperty(): ?Reservation
    {
        if (! $this->reservationId) {
            return null;
        }

        return Reservation::where('tenant_id', Filament::getTenant()?->id)->find($this->reservationId);
    }

    public function seatReservation(): void
    {
        if (! $this->reservationId) {
            return;
        }

        $reservation = Reservation::where('tenant_id', Filament::getTenant()?->id)->find($this->reservationId);

        if (! $reservation) {
            return;
        }

        // Update reservation status to seated
        $reservation->update(['status' => 'seated']);

        // Set customer info if available
        if ($reservation->customer_id) {
            $this->customerId = $reservation->customer_id;
        }

        $this->reservationId = null;

        Notification::make()
            ->title('Reservasi ditempatkan')
            ->body("Tamu {$reservation->customer_name} sudah di tempatkan di meja ini.")
            ->success()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | CLEAR TABLE / RESET
    |--------------------------------------------------------------------------
    */

    public function clearTable(): void
    {
        $this->tableId = null;
        $this->activeTableId = null;
        $this->currentBillId = null;
        $this->reservationId = null;
        $this->cart = [];
        $this->customerId = null;
        $this->customerName = null;
        $this->paymentMethod = 'cash';
        $this->paidAmount = 0;
        $this->paymentNotes = '';
        $this->showCheckout = false;
        $this->resetDiscountState();

        // Reset bulk counter mode state
        $this->isBulkCounterMode = false;
        $this->bulkCounterSaleIds = [];

        // Reset QRIS state
        $this->resetQrisState();

        // Reset VA state
        $this->resetVaState();
    }

    /**
     * Bill meja yang sedang dibuka, dikunci untuk ditulis. Menolak kalau kasir lain sudah membayar atau membatalkannya.
     */
    protected function lockedOpenBill(int $tenantId): Sale
    {
        $bill = Sale::where('id', $this->currentBillId)->where('tenant_id', $tenantId)->lockForUpdate()->first();

        if (! $bill || $bill->payment_status === 'paid' || in_array($bill->status, ['completed', 'cancelled'], true)) {
            throw new \Exception('Tagihan meja ini sudah dibayar atau dibatalkan. Muat ulang halaman.');
        }

        return $bill;
    }

    /**
     * Sale pending untuk QRIS/VA. Bill meja yang sedang dibuka diubah di tempat (id dan kartu dapur tetap); selain itu sale baru.
     *
     * @param  array<string, mixed>  $pricing
     */
    protected function pendingGatewaySale(string $method, int $tenantId, array $pricing, float $subtotal, float $taxAmount, float $grandTotal): Sale
    {
        return DB::transaction(function () use ($method, $tenantId, $pricing, $subtotal, $taxAmount, $grandTotal): Sale {
            $bill = $this->currentBillId !== null ? $this->lockedOpenBill($tenantId) : null;
            $this->promotionEngine()->claim($pricing, $bill?->id);

            $attributes = [
                'customer_id' => $this->customerId ? Customer::where('tenant_id', $tenantId)->whereKey($this->customerId)->value('id') : $bill?->customer_id,
                'customer_name' => $this->customerNameValue() ?? $bill?->customer_name,
                'status' => 'pending',
                'payment_method' => $method,
                'subtotal' => $subtotal,
                'discount' => $pricing['discount'],
                'promotion_id' => $pricing['promotion_id'],
                'voucher_code' => $pricing['voucher_code'],
                'tax' => $taxAmount,
                'grand_total' => $grandTotal,
                'paid_amount' => 0,
                'change_amount' => 0,
                'payment_status' => 'pending',
                'paywuz_fee' => $this->paywuzFee,
                'paywuz_fee_by_merchant' => $this->paywuzFeeByMerchant,
                'notes' => $this->paymentNotes ?: null,
            ];

            if ($bill) {
                $bill->update($attributes);
                SaleItem::where('sale_id', $bill->id)->delete();
                $sale = $bill;
            } else {
                $sale = Sale::create($attributes + [
                    'tenant_id' => $tenantId,
                    'table_id' => $this->selectedTable?->id,
                    'reservation_id' => $this->reservationId,
                    'user_id' => Auth::id(),
                    'invoice_number' => $this->generateInvoiceNumber($tenantId),
                    'source' => 'pos',
                ]);
            }

            foreach ($this->cart as $cartKey => $item) {
                $this->storeCartLine($sale, $item, (float) ($pricing['lines'][$cartKey]['discount'] ?? 0));
            }

            return $sale;
        });
    }

    /**
     * Buang sale pending QRIS/VA yang batal: bill meja kembali jadi tagihan terbuka (item tetap), sale baru dihapus.
     */
    protected function discardPendingGatewaySale(Sale $sale): void
    {
        if ($this->currentBillId !== null && (int) $sale->id === (int) $this->currentBillId) {
            $sale->update(['status' => 'open', 'payment_method' => null, 'payment_status' => 'pending', 'paywuz_transaction_id' => null, 'paywuz_qr_url' => null, 'paywuz_status' => null, 'paywuz_fee' => 0]);

            return;
        }

        $sale->items()->delete();
        $sale->delete();
    }

    /*
    |--------------------------------------------------------------------------
    | QRIS PAYMENT METHODS
    |--------------------------------------------------------------------------
    */

    protected function resetQrisState(): void
    {
        $this->qrisTransactionId = null;
        $this->qrisImageUrl = null;
        $this->isGeneratingQr = false;
        $this->isCheckingPayment = false;
        $this->currentQrisSale = null;
    }

    public function generateQrisPayment(): void
    {
        if ($this->paymentMethod !== 'qris') {
            return;
        }

        if (empty($this->cart)) {
            Notification::make()
                ->title('Keranjang kosong')
                ->danger()
                ->send();

            return;
        }

        if ($this->isBulkCounterMode) {
            // shortcut: pesanan bayar-di-kasir yang dilebur hanya tunai/EDC/transfer; QRIS/VA perlu melebur sale pending dulu
            Notification::make()
                ->title('Pesanan bayar di kasir hanya bisa dibayar tunai, EDC, atau transfer')
                ->danger()
                ->send();

            return;
        }

        $tenant = Filament::getTenant();

        if (! $tenant) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        $this->isGeneratingQr = true;

        try {
            $tenantId = (int) $tenant->getKey();

            if ($shortage = $this->cartStockShortage($tenantId)) {
                throw new \Exception($shortage);
            }

            $pricing = $this->pricing();

            if ($this->appliedVoucher && $pricing['voucher_error']) {
                throw new \Exception('Voucher tidak bisa dipakai: '.$pricing['voucher_error']);
            }

            $subtotal = (float) $pricing['gross'];
            $taxAmount = (float) $this->taxAmount;
            $grandTotal = (float) $this->total;

            $sale = $this->pendingGatewaySale('qris', $tenantId, $pricing, $subtotal, $taxAmount, $grandTotal);

            $invoiceNumber = $sale->invoice_number;

            // Call Paywuz to create QR
            $paywuz = new PaywuzService($tenantId);

            if (! $paywuz->isConfigured() || ! $paywuz->isEnabled()) {
                // Paywuz not configured - use fallback QR
                $sale->update([
                    'paywuz_transaction_id' => 'DEMO-'.$invoiceNumber,
                    'paywuz_status' => 'pending',
                ]);

                $this->currentQrisSale = $sale;
                $this->qrisTransactionId = 'DEMO-'.$invoiceNumber;
                $this->qrisImageUrl = null;
                $this->isGeneratingQr = false;

                Notification::make()
                    ->title('QR Generated (Demo Mode)')
                    ->body('Paywuz belum dikonfigurasi. Gunakan mode demo.')
                    ->warning()
                    ->send();

                return;
            }

            $payer = $this->customerId ? Customer::where('tenant_id', $tenantId)->whereKey($this->customerId)->first() : null;
            $response = $paywuz->createDynamicQr(
                $invoiceNumber,
                $grandTotal,
                ['customerName' => $payer?->name, 'phone' => $payer?->phone, 'email' => $payer?->email]
            );

            if (isset($response['success']) && $response['success']) {
                $data = $response['data'] ?? [];
                $transactionId = $data['id'] ?? null;
                // paymentNumber = string QRIS untuk dirender jadi QR; paymentUrl hanya halaman bayar hosted
                $paymentUrl = $data['paymentNumber'] ?? $data['paymentUrl'] ?? null;
                $paywuzStatus = $data['status'] ?? 'pending';

                $sale->update([
                    'paywuz_transaction_id' => $transactionId,
                    'paywuz_qr_url' => $paymentUrl,
                    'paywuz_status' => $paywuzStatus,
                ]);

                $this->currentQrisSale = $sale->fresh();
                $this->qrisTransactionId = $transactionId;
                $this->qrisImageUrl = $paymentUrl;

                // Dispatch QR generated event
                $this->dispatch('qris-generated', [
                    'transactionId' => $transactionId,
                    'amount' => $grandTotal,
                ]);

                // Show appropriate notification
                if ($paywuzStatus === 'cancelled') {
                    Notification::make()
                        ->title('QR Generated (Demo Mode)')
                        ->body('Transaction created in sandbox mode.')
                        ->warning()
                        ->send();
                } else {
                    Notification::make()
                        ->title('QR Generated')
                        ->body('Tunjukkan QR ke customer.')
                        ->success()
                        ->send();
                }
            } else {
                Notification::make()
                    ->title('Gagal membuat QR')
                    ->body($response['message'] ?? 'Terjadi kesalahan')
                    ->danger()
                    ->send();

                $this->discardPendingGatewaySale($sale);
            }
        } catch (Throwable $e) {
            Notification::make()
                ->title('Error')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->isGeneratingQr = false;
    }

    public function checkQrisPaymentStatus(): void
    {
        if (! $this->currentQrisSale) {
            return;
        }

        $this->isCheckingPayment = true;

        try {
            $tenant = Filament::getTenant();

            if (! $tenant) {
                $this->isCheckingPayment = false;

                return;
            }

            $tenantId = (int) $tenant->getKey();
            $paywuz = new PaywuzService($tenantId);

            // Check status from Paywuz
            if ($this->currentQrisSale->paywuz_transaction_id && ! str_starts_with($this->currentQrisSale->paywuz_transaction_id, 'DEMO-')) {
                $status = $paywuz->inquiry($this->currentQrisSale->invoice_number);

                if (isset($status['data']['status'])) {
                    $this->currentQrisSale->update([
                        'paywuz_status' => $status['data']['status'],
                    ]);
                }
            }

            // Reload sale
            $this->currentQrisSale = $this->currentQrisSale->fresh();

            // Check if paid
            if (in_array($this->currentQrisSale->paywuz_status, ['success', 'paid', 'settlement'], true) || $this->currentQrisSale->payment_status === 'paid') {
                $this->confirmQrisPayment();
            } elseif (in_array($this->currentQrisSale->paywuz_status, ['expired', 'failed', 'cancelled'], true)) {
                Notification::make()
                    ->title('QR Expired/Failed')
                    ->body('Silakan generate QR baru')
                    ->danger()
                    ->send();

                $this->resetQrisState();
            } elseif (str_starts_with($this->currentQrisSale->paywuz_transaction_id ?? '', 'DEMO-')) {
                // DEMO MODE: Show warning but DO NOT auto-confirm
                // Staff must manually click "Konfirmasi Manual" button
                Notification::make()
                    ->title('Demo Mode - Perlu Konfirmasi Manual')
                    ->body('Di mode demo, silakan konfirmasi pembayaran secara manual setelah menerima uang dari customer.')
                    ->warning()
                    ->send();
                // Do NOT auto-confirm - this is a security fix
            }
            // For pending status without DEMO prefix, wait for actual payment
        } catch (Throwable $e) {
            // Silent fail for status check
        }

        $this->isCheckingPayment = false;
    }

    public function confirmQrisPayment(): void
    {
        if (! $this->currentQrisSale) {
            return;
        }

        // Hanya setelah gateway (webhook/inquiry) menyatakan lunas, atau mode demo; aksi ini bisa dipanggil dari browser
        $fresh = $this->currentQrisSale->fresh();
        $isDemo = str_starts_with((string) $fresh?->paywuz_transaction_id, 'DEMO-');
        if (! $fresh || (! $isDemo && $fresh->payment_status !== 'paid' && ! in_array($fresh->paywuz_status, ['success', 'paid', 'settlement'], true))) {
            Notification::make()->title('Pembayaran belum terkonfirmasi gateway')->warning()->send();

            return;
        }

        try {
            $sale = $fresh;

            // Meja tetap terisi sampai ditutup lewat halaman Meja; markPaid mengurus status, Payment, dan stok.
            $sale->markPaid('qris', $sale->paywuz_transaction_id, $this->paymentNotes ?: null);
            $this->closePaidNamedBill($sale);

            // Dispatch success event
            $receiptUrl = route('receipt.show', [
                'tenant' => Filament::getTenant()?->getRouteKey(),
                'sale' => $sale->getRouteKey(),
            ]).'?size=80mm';

            $this->lastPaidDisplay = ['invoice' => $sale->invoice_number, 'total' => (float) $sale->grand_total, 'paid' => (float) $sale->grand_total, 'change' => 0.0, 'method' => (string) $sale->payment_method, 'at' => time()];

            $this->dispatch(
                'payment-success',
                invoice: $sale->invoice_number,
                total: $sale->grand_total,
                change: 0,
                receiptUrl: $receiptUrl,
                pointsEarned: 0,
                receipt: $this->receiptPayload($sale),
                paymentMethod: (string) $sale->payment_method
            );

            // Reset POS
            $this->cart = [];
            $this->search = '';
            $this->showCheckout = false;
            $this->paymentMethod = 'cash';
            $this->paidAmount = 0;
            $this->customerId = null;
            $this->paymentNotes = '';
            $this->resetDiscountState();
            $this->tableId = null;
            $this->activeTableId = null;
            $this->currentBillId = null;
            $this->resetQrisState();

            Notification::make()
                ->title('Pembayaran QRIS Berhasil')
                ->success()
                ->send();

        } catch (Throwable $e) {
            Notification::make()
                ->title('Error')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function cancelQrisPayment(): void
    {
        if ($this->currentQrisSale) {
            // Pelanggan keburu bayar (webhook): selesaikan, jangan dihapus
            if ($this->currentQrisSale->fresh()?->payment_status === 'paid') {
                $this->confirmQrisPayment();

                return;
            }

            $this->discardPendingGatewaySale($this->currentQrisSale);
        }

        $this->resetQrisState();

        Notification::make()
            ->title('QRIS Dibatalkan')
            ->warning()
            ->send();
    }

    public function confirmDemoQrisPayment(): void
    {
        // Manual confirmation for DEMO mode only
        if (! $this->currentQrisSale || ! str_starts_with($this->currentQrisSale->paywuz_transaction_id ?? '', 'DEMO-')) {
            return;
        }

        $this->confirmQrisPayment();
    }

    /*
    |--------------------------------------------------------------------------
    | QR CODE URL
    |--------------------------------------------------------------------------
    */

    public function getQrisCodeUrlProperty(): ?string
    {
        // Use payment URL from Paywuz to generate QR
        if ($this->qrisImageUrl) {
            // Generate QR from payment URL with explicit format
            return 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&format=png&margin=2&data='.urlencode($this->qrisImageUrl);
        }

        // Fallback to QR server if no payment URL
        if ($this->qrisTransactionId) {
            return 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&format=png&margin=2&data='.urlencode('PAY:'.$this->qrisTransactionId);
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | GENERATE DEMO VA NUMBER
    |--------------------------------------------------------------------------
    */

    protected function generateDemoVaNumber(string $bankCode, string $invoiceNumber): string
    {
        // Generate bank-specific VA numbers
        // Each bank has different VA prefix patterns
        $prefixes = [
            'bca' => '880',      // BCA VA prefix
            'bni' => '881',      // BNI VA prefix
            'bri' => '002',      // BRI VA prefix
            'mandiri' => '886',  // Mandiri VA prefix
            'permata' => '013',  // Permata VA prefix
        ];

        $prefix = $prefixes[strtolower($bankCode)] ?? '880';
        $randomPart = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        return $prefix.$randomPart;
    }

    /*
    |--------------------------------------------------------------------------
    | VIRTUAL ACCOUNT PAYMENT METHODS
    |--------------------------------------------------------------------------
    */

    protected function resetVaState(): void
    {
        $this->vaTransactionId = null;
        $this->vaAccountNumber = null;
        $this->vaBankCode = null;
        $this->vaBankName = null;
        $this->vaExpiryTime = null;
        $this->vaPaymentUrl = null;
        $this->isGeneratingVa = false;
        $this->isCheckingVaPayment = false;
        $this->currentVaSale = null;
    }

    public function getAvailableBanksProperty(): array
    {
        $paywuz = new PaywuzService;

        return $paywuz->getAvailableBanks();
    }

    public function generateVaPayment(string $bankCode): void
    {
        if ($this->paymentMethod !== 'va') {
            return;
        }

        if (empty($this->cart)) {
            Notification::make()
                ->title('Keranjang kosong')
                ->danger()
                ->send();

            return;
        }

        if ($this->isBulkCounterMode) {
            // shortcut: pesanan bayar-di-kasir yang dilebur hanya tunai/EDC/transfer; QRIS/VA perlu melebur sale pending dulu
            Notification::make()
                ->title('Pesanan bayar di kasir hanya bisa dibayar tunai, EDC, atau transfer')
                ->danger()
                ->send();

            return;
        }

        $tenant = Filament::getTenant();

        if (! $tenant) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        $this->isGeneratingVa = true;
        $this->vaBankCode = $bankCode;

        try {
            $tenantId = (int) $tenant->getKey();
            $banks = $this->availableBanks;
            $bankName = $banks[$bankCode]['name'] ?? 'Bank';
            $this->vaBankName = $bankName;

            if ($shortage = $this->cartStockShortage($tenantId)) {
                throw new \Exception($shortage);
            }

            $pricing = $this->pricing();

            if ($this->appliedVoucher && $pricing['voucher_error']) {
                throw new \Exception('Voucher tidak bisa dipakai: '.$pricing['voucher_error']);
            }

            $subtotal = (float) $pricing['gross'];
            $taxAmount = (float) $this->taxAmount;
            $grandTotal = (float) $this->total;

            $sale = $this->pendingGatewaySale('va', $tenantId, $pricing, $subtotal, $taxAmount, $grandTotal);

            $invoiceNumber = $sale->invoice_number;

            // Call Paywuz to create VA
            $paywuz = new PaywuzService($tenantId);

            // Get customer info if available
            $customerName = null;
            $customerEmail = null;
            $customerPhone = null;
            if ($this->customerId) {
                $customer = Customer::where('tenant_id', $tenantId)->whereKey($this->customerId)->first();
                if ($customer) {
                    $customerName = $customer->name;
                    $customerEmail = $customer->email;
                    $customerPhone = $customer->phone;
                }
            }

            if (! $paywuz->isConfigured() || ! $paywuz->isEnabled()) {
                // Paywuz not configured - use demo VA
                $demoVaNumber = '88'.rand(100000000, 999999999);
                $sale->update([
                    'paywuz_transaction_id' => 'DEMO-VA-'.$invoiceNumber,
                    'paywuz_qr_url' => $demoVaNumber,
                    'paywuz_status' => 'pending',
                ]);

                $this->currentVaSale = $sale;
                $this->vaTransactionId = 'DEMO-VA-'.$invoiceNumber;
                $this->vaAccountNumber = $demoVaNumber;
                $this->vaExpiryTime = now()->addHours(24)->format('d M Y H:i');
                $this->isGeneratingVa = false;

                Notification::make()
                    ->title('VA Generated (Demo Mode)')
                    ->body("No. VA: {$demoVaNumber}")
                    ->warning()
                    ->send();

                return;
            }

            $response = $paywuz->createVirtualAccount(
                $invoiceNumber,
                $grandTotal,
                $bankCode,
                $customerName,
                $customerEmail,
                $customerPhone
            );

            if (isset($response['success']) && $response['success']) {
                $data = $response['data'] ?? [];
                $transactionId = $data['id'] ?? $data['transactionId'] ?? null;
                // Paywuz returns paymentNumber for VA
                $accountNumber = $data['paymentNumber'] ?? $data['accountNumber'] ?? $data['vaNumber'] ?? null;
                $expiryTime = $data['expiresAt'] ?? $data['expiryTime'] ?? $data['expiredAt'] ?? null;
                $paymentUrl = $data['paymentUrl'] ?? null;

                $sale->update([
                    'paywuz_transaction_id' => $transactionId,
                    'paywuz_qr_url' => $paymentUrl,
                    'paywuz_status' => 'pending',
                ]);

                $this->currentVaSale = $sale->fresh();
                $this->vaTransactionId = $transactionId;
                $this->vaAccountNumber = $accountNumber;
                $this->vaPaymentUrl = $paymentUrl;
                $this->vaExpiryTime = $expiryTime ? date('d M Y H:i', strtotime($expiryTime)) : now()->addHours(24)->format('d M Y H:i');

                if ($accountNumber) {
                    Notification::make()
                        ->title('Virtual Account Generated')
                        ->body("No. VA: {$accountNumber}")
                        ->success()
                        ->send();
                } else {
                    Notification::make()
                        ->title('Link Pembayaran Dibuat')
                        ->body('Customer pilih bank di link pembayaran')
                        ->success()
                        ->send();
                }
            } else {
                // API failed - use demo mode with generated VA number
                $demoVaNumber = $this->generateDemoVaNumber($bankCode, $invoiceNumber);

                $sale->update([
                    'paywuz_transaction_id' => 'DEMO-VA-'.$invoiceNumber,
                    'paywuz_qr_url' => $demoVaNumber,
                    'paywuz_status' => 'pending',
                ]);

                $this->currentVaSale = $sale->fresh();
                $this->vaTransactionId = 'DEMO-VA-'.$invoiceNumber;
                $this->vaAccountNumber = $demoVaNumber;
                $this->vaExpiryTime = now()->addHours(24)->format('d M Y H:i');

                Notification::make()
                    ->title('VA Generated (Demo Mode)')
                    ->body("No. VA: {$demoVaNumber}")
                    ->warning()
                    ->send();
            }
        } catch (Throwable $e) {
            Notification::make()
                ->title('Error')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->isGeneratingVa = false;
    }

    public function checkVaPaymentStatus(): void
    {
        if (! $this->currentVaSale) {
            return;
        }

        $this->isCheckingVaPayment = true;

        try {
            $tenant = Filament::getTenant();

            if (! $tenant) {
                $this->isCheckingVaPayment = false;

                return;
            }

            $tenantId = (int) $tenant->getKey();
            $paywuz = new PaywuzService($tenantId);

            // Check status from Paywuz
            if ($this->currentVaSale->paywuz_transaction_id && ! str_starts_with($this->currentVaSale->paywuz_transaction_id, 'DEMO-')) {
                $status = $paywuz->inquiry($this->currentVaSale->invoice_number);

                if (isset($status['data']['status'])) {
                    $this->currentVaSale->update([
                        'paywuz_status' => $status['data']['status'],
                    ]);
                }
            }

            // Reload sale
            $this->currentVaSale = $this->currentVaSale->fresh();

            // Check if paid
            if (in_array($this->currentVaSale->paywuz_status, ['success', 'paid', 'settlement'], true) || $this->currentVaSale->payment_status === 'paid') {
                $this->confirmVaPayment();
            } elseif (in_array($this->currentVaSale->paywuz_status, ['expired', 'failed', 'cancelled'], true)) {
                Notification::make()
                    ->title('VA Expired/Failed')
                    ->body('Silakan generate VA baru')
                    ->danger()
                    ->send();

                $this->resetVaState();
            }
        } catch (Throwable $e) {
            // Silent fail for status check
        }

        $this->isCheckingVaPayment = false;
    }

    public function confirmVaPayment(): void
    {
        if (! $this->currentVaSale) {
            return;
        }

        // Hanya setelah gateway (webhook/inquiry) menyatakan lunas, atau mode demo; aksi ini bisa dipanggil dari browser
        $fresh = $this->currentVaSale->fresh();
        $isDemo = str_starts_with((string) $fresh?->paywuz_transaction_id, 'DEMO-');
        if (! $fresh || (! $isDemo && $fresh->payment_status !== 'paid' && ! in_array($fresh->paywuz_status, ['success', 'paid', 'settlement'], true))) {
            Notification::make()->title('Pembayaran belum terkonfirmasi gateway')->warning()->send();

            return;
        }

        try {
            $sale = $fresh;

            // Meja tetap terisi sampai ditutup lewat halaman Meja; markPaid mengurus status, Payment, dan stok.
            $sale->markPaid('va', $sale->paywuz_transaction_id, $this->paymentNotes ?: null);
            $this->closePaidNamedBill($sale);

            // Dispatch success event
            $receiptUrl = route('receipt.show', [
                'tenant' => Filament::getTenant()?->getRouteKey(),
                'sale' => $sale->getRouteKey(),
            ]).'?size=80mm';

            $this->lastPaidDisplay = ['invoice' => $sale->invoice_number, 'total' => (float) $sale->grand_total, 'paid' => (float) $sale->grand_total, 'change' => 0.0, 'method' => (string) $sale->payment_method, 'at' => time()];

            $this->dispatch(
                'payment-success',
                invoice: $sale->invoice_number,
                total: $sale->grand_total,
                change: 0,
                receiptUrl: $receiptUrl,
                pointsEarned: 0,
                receipt: $this->receiptPayload($sale),
                paymentMethod: (string) $sale->payment_method
            );

            // Reset POS
            $this->cart = [];
            $this->search = '';
            $this->showCheckout = false;
            $this->paymentMethod = 'cash';
            $this->paidAmount = 0;
            $this->customerId = null;
            $this->paymentNotes = '';
            $this->resetDiscountState();
            $this->tableId = null;
            $this->activeTableId = null;
            $this->currentBillId = null;
            $this->resetVaState();

            Notification::make()
                ->title('Pembayaran Virtual Account Berhasil')
                ->success()
                ->send();

        } catch (Throwable $e) {
            Notification::make()
                ->title('Error')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function cancelVaPayment(): void
    {
        if ($this->currentVaSale) {
            // Pelanggan keburu bayar (webhook): selesaikan, jangan dihapus
            if ($this->currentVaSale->fresh()?->payment_status === 'paid') {
                $this->confirmVaPayment();

                return;
            }

            $this->discardPendingGatewaySale($this->currentVaSale);
        }

        $this->resetVaState();

        Notification::make()
            ->title('Virtual Account Dibatalkan')
            ->warning()
            ->send();
    }
}

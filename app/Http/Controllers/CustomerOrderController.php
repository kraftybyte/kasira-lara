<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\PaywuzService;
use App\Services\Plan;
use App\Services\PromotionEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CustomerOrderController extends Controller
{
    public function show(string $tenantSlug, Table $table)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');

        // SECURITY: Check table ownership and active status
        if ($table->tenant_id !== $tenant->id || ! $table->is_active) {
            abort(404);
        }

        if (! Plan::allows($tenant, 'qr_table')) {
            return response()->view('customer.unavailable', ['tenant' => $tenant], 403);
        }

        $products = Product::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->with(['category', 'modifiers'])
            ->orderBy('name')
            ->get()
            ->groupBy('category_id');

        // Check for pending/unpaid counter order for this table
        $pendingSale = Sale::where('table_id', $table->id)
            ->where('source', 'customer')
            ->where('status', 'pending')
            ->where('payment_method', 'counter')
            ->orderByDesc('created_at')
            ->first();

        // Check individual payment method settings from TenantSetting
        $tenantSetting = TenantSetting::where('tenant_id', $tenant->id)->first();

        $active = $this->activePaymentMethods($tenant, $tenantSetting);

        // Label promo di menu: harga setelah promo per produk (promo otomatis saja) dan promo transaksi yang sedang berlaku.
        // shortcut: dinilai saat menu dibuka; checkout menghitung ulang, jadi happy hour yang berakhir saat pelanggan memilih akan berbeda di halaman bayar.
        $engine = new PromotionEngine($tenant);
        $allProducts = $products->flatten(1);
        $promoLines = $engine->apply($allProducts->mapWithKeys(fn (Product $p) => [$p->id => ['product_id' => $p->id, 'quantity' => 1, 'total' => (float) $p->selling_price]])->all())['lines'];
        $promoPrices = collect($promoLines)
            ->filter(fn (array $line) => $line['discount'] > 0)
            ->map(fn (array $line, int $id) => ['price' => (float) $allProducts->firstWhere('id', $id)->selling_price - $line['discount'], 'label' => $line['promotion_name']])
            ->all();

        return view('customer.order', [
            'promoPrices' => $promoPrices,
            'orderPromos' => $engine->activeOrderPromos(),
            'tenant' => $tenant,
            'table' => $table,
            'products' => $products,
            'completedSale' => null, // Don't show completed sale banner on order page
            'pendingSale' => $pendingSale,
            'isQrisActive' => $active['qris'],
            'isVaActive' => $active['transfer'],
            'isCounterActive' => $active['counter'],
        ]);
    }

    /**
     * Metode bayar yang boleh dipilih pelanggan, sesuai pengaturan toko. Dipakai halaman pesan dan checkout agar tidak bisa berbeda.
     *
     * @return array{qris: bool, transfer: bool, counter: bool}
     */
    protected function activePaymentMethods(Tenant $tenant, ?TenantSetting $tenantSetting): array
    {
        $paywuz = new PaywuzService($tenant->id);

        return [
            'qris' => $paywuz->isConfigured() && $paywuz->isEnabled() && (bool) ($tenantSetting?->table_qr_qris_auto ?? false),
            'transfer' => $paywuz->isConfigured() && (bool) ($tenantSetting?->table_qr_va ?? false),
            'counter' => (bool) ($tenantSetting?->table_qr_pay_at_counter ?? false),
        ];
    }

    public function checkout(Request $request, string $tenantSlug, Table $table)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');
        abort_unless(Plan::allows($tenant, 'qr_table'), 403, 'Pemesanan lewat QR meja tidak termasuk paket toko ini.');

        if ($table->tenant_id !== $tenant->id) {
            abort(404);
        }

        // Handle both JSON and array format
        $items = $request->input('items');

        if (is_string($items)) {
            $items = json_decode($items, true);
        }

        $request->merge(['items' => is_array($items) ? $items : []]);

        $tenantSetting = TenantSetting::where('tenant_id', $tenant->id)->first();

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.modifiers' => 'nullable|array',
            'items.*.modifiers.*' => 'integer',
            'payment_method' => ['required', Rule::in(array_keys(array_filter($this->activePaymentMethods($tenant, $tenantSetting))))],
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'customer_email' => 'nullable|email|max:255',
        ], [
            'items.required' => 'Pilih setidaknya satu produk untuk dipesan.',
            'items.*.quantity.min' => 'Jumlah pesanan tidak valid.',
            'payment_method.in' => 'Metode pembayaran ini tidak tersedia di toko ini.',
        ]);

        $items = $validated['items'];
        $paymentMethod = $validated['payment_method'];
        $paywuz = new PaywuzService($tenant->id);

        $subtotal = 0;
        $saleItems = [];

        foreach ($items as $item) {
            // Produk harus milik tenant ini dan aktif
            $product = Product::where('id', $item['product_id'])
                ->where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->first();

            if (! $product) {
                return redirect()->back()->with('error', 'Produk tidak valid atau tidak tersedia.');
            }

            $modifierTotal = 0;
            $itemModifiers = [];
            foreach ($item['modifiers'] ?? [] as $modId) {
                // Modifier harus milik produk ini
                $modifier = ProductModifier::where('id', $modId)
                    ->where('product_id', $product->id)
                    ->first();

                if (! $modifier) {
                    return redirect()->back()->with('error', "Pilihan tambahan untuk {$product->name} tidak valid.");
                }

                $modifierTotal += (float) $modifier->price_adjustment;
                $itemModifiers[] = $modifier;
            }

            $itemTotal = ($product->selling_price + $modifierTotal) * $item['quantity'];
            $subtotal += $itemTotal;

            $saleItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $item['quantity'],
                'unit_price' => $product->selling_price,
                'discount' => 0,
                'tax' => 0,
                'subtotal' => $itemTotal,
                'total' => $itemTotal,
                'modifiers' => $itemModifiers,
            ];
        }

        // Promo otomatis saja (happy hour, promo produk/kategori/transaksi); voucher dan diskon member hanya di kasir.
        $pricing = (new PromotionEngine($tenant))->apply($saleItems);
        foreach ($pricing['lines'] as $index => $line) {
            $saleItems[$index]['discount'] = $line['discount'];
            $saleItems[$index]['total'] = $saleItems[$index]['subtotal'] - $line['discount'];
        }
        $net = (float) $pricing['net'];

        // Harga sudah termasuk PPN: pajak dihitung mundur dari nilai setelah diskon, sekali di sini untuk semua metode.
        $taxAmount = $this->taxFromGross($net, $tenantSetting);

        $paywuzFee = 0;
        $feeByMerchant = $paywuz->isFeeByMerchant();
        if ($paymentMethod === 'qris' && $paywuz->isConfigured()) {
            $paywuzFee = $paywuz->calculateQrisFee($net)['fee'];
        }

        $attributes = [
            'customer_name' => $validated['customer_name'],
            'payment_method' => $paymentMethod,
            'notes' => $request->input('notes'),
            'subtotal' => $subtotal,
            'discount' => $pricing['discount'],
            'promotion_id' => $pricing['promotion_id'],
            'tax' => $taxAmount,
            'grand_total' => $net,
            'paywuz_fee' => 0,
            'paywuz_fee_by_merchant' => false,
        ];

        if ($paymentMethod === 'counter') {
            if ($appended = $this->appendToCounterOrder($tenant, $table, $saleItems, $tenantSetting, $pricing)) {
                return $appended;
            }

            $sale = $this->createSale($tenant, $table, $attributes, $saleItems, $pricing);

            return $this->redirectToPayment($tenant, $table, $sale)->with('info', 'Pesanan berhasil! Silakan bayar di kasir.');
        }

        if ($paymentMethod === 'transfer') {
            $sale = $this->createSale($tenant, $table, $attributes, $saleItems, $pricing);

            return $this->redirectToPayment($tenant, $table, $sale);
        }

        // QRIS via Paywuz: pelanggan membayar tagihan plus biaya gateway jika toko tidak menanggungnya.
        $sale = $this->createSale($tenant, $table, array_merge($attributes, [
            'grand_total' => $feeByMerchant ? $net : $net + $paywuzFee,
            'paywuz_fee' => $paywuzFee,
            'paywuz_fee_by_merchant' => $feeByMerchant,
        ]), $saleItems, $pricing);

        if (! $paywuz->isConfigured()) {
            return $this->redirectToPayment($tenant, $table, $sale)->with('warning', 'Paywuz belum dikonfigurasi. Silakan bayar di kasir.');
        }

        $response = $paywuz->createDynamicQr($sale->invoice_number, (float) $sale->grand_total, ['customerName' => $validated['customer_name'], 'phone' => $validated['customer_phone'] ?? null]);

        if (! ($response['success'] ?? false)) {
            Log::error('Paywuz QR Creation Failed', $response);
            $sale->items()->delete();
            $sale->delete();

            return redirect()->back()->with('error', 'Gagal membuat QR payment: '.($response['message'] ?? 'Unknown error'));
        }

        $sale->update([
            'paywuz_transaction_id' => $response['data']['id'] ?? null,
            'paywuz_qr_url' => $response['data']['paymentNumber'] ?? $response['data']['paymentUrl'] ?? null,
            'paywuz_status' => 'pending',
        ]);

        return $this->redirectToPayment($tenant, $table, $sale);
    }

    /**
     * PPN dihitung mundur dari harga yang sudah termasuk pajak.
     */
    protected function taxFromGross(float $gross, ?TenantSetting $setting): float
    {
        $rate = (float) ($setting?->tax_rate ?? 0);

        if (! ($setting?->show_tax ?? false) || $rate <= 0) {
            return 0.0;
        }

        return round($gross * ($rate / (100 + $rate)), 2);
    }

    /**
     * Sale baru beserta item-itemnya dalam satu transaksi; nomor invoice dibuat di transaksi yang sama.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $saleItems
     */
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $saleItems
     * @param  array<string, mixed>  $pricing  hasil PromotionEngine::apply(), promonya dikunci di transaksi yang sama
     */
    protected function createSale(Tenant $tenant, Table $table, array $attributes, array $saleItems, array $pricing): Sale
    {
        return DB::transaction(function () use ($tenant, $table, $attributes, $saleItems, $pricing): Sale {
            (new PromotionEngine($tenant))->claim($pricing);

            $sale = Sale::create(array_merge([
                'tenant_id' => $tenant->id,
                'table_id' => $table->id,
                'user_id' => Auth::id(),
                'invoice_number' => $this->nextInvoiceNumber($tenant),
                'status' => 'pending',
                'source' => 'customer',
                'discount' => 0,
                'paid_amount' => 0,
                'change_amount' => 0,
                'payment_status' => 'pending',
            ], $attributes));

            $this->createSaleItems($sale, $saleItems);

            if ($table->status === 'available') {
                $table->update(['status' => 'active']);
            }

            return $sale;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $saleItems
     */
    protected function createSaleItems(Sale $sale, array $saleItems): void
    {
        foreach ($saleItems as $item) {
            $modifiers = $item['modifiers'] ?? [];
            unset($item['modifiers']);

            $saleItem = SaleItem::create(array_merge(['sale_id' => $sale->id], $item));

            foreach ($modifiers as $modifier) {
                SaleItemModifier::create([
                    'sale_item_id' => $saleItem->id,
                    'product_modifier_id' => $modifier->id,
                    'modifier_name' => $modifier->name,
                    'price' => $modifier->price_adjustment,
                ]);
            }
        }
    }

    /**
     * Nomor urut harian per tenant. Harus dipanggil di dalam transaksi yang sama dengan Sale::create.
     */
    protected function nextInvoiceNumber(Tenant $tenant): string
    {
        $prefix = 'INV-'.now()->format('Ymd').'-';

        $number = Sale::where('tenant_id', $tenant->id)
            ->where('invoice_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('invoice_number')
            ->map(fn (string $invoice) => (int) explode('-', substr($invoice, strlen($prefix)))[0])
            ->max() ?? 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT).'-'.substr(now()->format('Hisu'), -6);
    }

    /**
     * Tambahkan item ke pesanan kasir yang masih pending di meja ini, jika ada.
     *
     * @param  array<int, array<string, mixed>>  $saleItems
     */
    /**
     * @param  array<int, array<string, mixed>>  $saleItems
     * @param  array<string, mixed>  $pricing
     */
    protected function appendToCounterOrder(Tenant $tenant, Table $table, array $saleItems, ?TenantSetting $tenantSetting, array $pricing): ?RedirectResponse
    {
        $existingOrder = DB::transaction(function () use ($tenant, $table, $saleItems, $tenantSetting, $pricing): ?Sale {
            $existingOrder = Sale::where('table_id', $table->id)
                ->where('source', 'customer')
                ->where('payment_method', 'counter')
                ->where('status', 'pending')
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if (! $existingOrder) {
                return null;
            }

            // shortcut: hanya promo per baris item baru yang ditambahkan; promo per transaksi pesanan lama tidak dihitung ulang
            // karena pesanan bayar-di-kasir dinilai ulang seluruhnya oleh POS saat dibayar.
            (new PromotionEngine($tenant))->claim(['lines' => $pricing['lines'], 'order' => ['promotion_id' => null], 'promotion_id' => null], $existingOrder->id);
            $this->createSaleItems($existingOrder, $saleItems);

            $gross = (float) $existingOrder->subtotal + (float) array_sum(array_column($saleItems, 'subtotal'));
            $discount = (float) $existingOrder->discount + (float) array_sum(array_column($saleItems, 'discount'));
            $net = $gross - $discount;
            $tax = $this->taxFromGross($net, $tenantSetting);

            $existingOrder->update([
                'subtotal' => $gross,
                'discount' => $discount,
                'tax' => $tax,
                'grand_total' => $net,
            ]);

            return $existingOrder;
        });

        if (! $existingOrder) {
            return null;
        }

        if ($table->status === 'available') {
            $table->update(['status' => 'active']);
        }

        return $this->redirectToPayment($tenant, $table, $existingOrder)->with('success', 'Item ditambahkan ke pesanan yang sudah ada!');
    }

    protected function redirectToPayment(Tenant $tenant, Table $table, Sale $sale): RedirectResponse
    {
        return redirect()->route('customer.order.payment', [
            'tenant' => $tenant->getRouteKey(),
            'table' => $table->id,
            'sale' => $sale->id,
        ]);
    }

    public function payment(string $tenantSlug, Table $table, Sale $sale)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');

        if ($table->tenant_id !== $tenant->id || $sale->table_id !== $table->id) {
            abort(404);
        }

        // Check if already paid
        if ($sale->status === 'completed' || $sale->payment_status === 'paid') {
            return redirect()->route('customer.order.success', [
                'tenant' => $tenant->slug ?? $tenant->id,
                'table' => $table->id,
                'sale' => $sale->id,
            ]);
        }

        // String QRIS dari Paywuz (dirender jadi QR di view)
        $qrData = $sale->payment_method === 'qris' && $sale->paywuz_transaction_id ? $sale->paywuz_qr_url : null;

        // Get tenant settings for dynamic bank accounts
        $tenantSetting = TenantSetting::where('tenant_id', $tenant->id)->first();

        return view('customer.payment', [
            'tenant' => $tenant,
            'table' => $table,
            'sale' => $sale,
            'qrData' => $qrData,
            'tenantSetting' => $tenantSetting,
        ]);
    }

    public function paymentConfirm(Request $request, string $tenantSlug, Table $table, Sale $sale)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');

        if ($table->tenant_id !== $tenant->id || $sale->table_id !== $table->id) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Not found'], 404);
            }
            abort(404);
        }

        // Check if already paid or completed (staff marked it as completed)
        if ($sale->payment_status === 'paid' || $sale->status === 'completed') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'redirect' => route('customer.order.success', [
                        'tenant' => $tenant->slug ?? $tenant->id,
                        'table' => $table->id,
                        'sale' => $sale->id,
                    ]),
                ]);
            }

            return redirect()->route('customer.order.success', [
                'tenant' => $tenant->slug ?? $tenant->id,
                'table' => $table->id,
                'sale' => $sale->id,
            ]);
        }

        // Check payment status via Paywuz if transaction exists
        if ($sale->paywuz_transaction_id) {
            $paywuz = new PaywuzService($tenant->id);
            $status = $paywuz->inquiry($sale->invoice_number);

            if (isset($status['data']['status'])) {
                $paywuzStatus = $status['data']['status'];

                // Update local status
                $sale->update([
                    'paywuz_status' => $paywuzStatus,
                ]);

                if (in_array($paywuzStatus, ['success', 'paid', 'settlement'], true)) {
                    $sale->markPaid($sale->payment_method ?: 'qris', $sale->paywuz_transaction_id);

                    // NOTE: Table stays occupied until kasir explicitly closes it
                    // DO NOT auto-release table after payment

                    $redirectUrl = route('customer.order.success', [
                        'tenant' => $tenant->slug ?? $tenant->id,
                        'table' => $table->id,
                        'sale' => $sale->id,
                    ]);

                    if ($request->expectsJson()) {
                        return response()->json(['success' => true, 'redirect' => $redirectUrl]);
                    }

                    return redirect($redirectUrl)->with('success', 'Pembayaran berhasil!');
                }

                if (in_array($paywuzStatus, ['expired', 'failed', 'cancelled'], true)) {
                    if ($request->expectsJson()) {
                        return response()->json(['success' => false, 'message' => 'Payment expired atau failed'], 400);
                    }

                    return redirect()->back()->with('error', 'Payment expired atau failed. Silakan coba lagi.');
                }
            }
        }

        // ============================================================
        // SECURITY FIX CWE-841: Payment bypass prevention
        // For transfer payment, require staff confirmation - cannot auto-verify
        // ============================================================
        if ($sale->payment_method === 'transfer') {
            // Transfer payments require manual staff verification
            // DO NOT auto-mark as paid - this prevents fake payment claims
            Log::warning('CustomerOrderController: Transfer payment confirmation attempted - requires staff verification', [
                'sale_id' => $sale->id,
                'invoice' => $sale->invoice_number,
                'table_id' => $table->id,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran transfer memerlukan verifikasi dari staff. Silakan tunjukkan bukti transfer ke kasir.',
                ], 403);
            }

            return redirect()->back()->with('error', 'Pembayaran transfer memerlukan verifikasi dari staff. Silakan tunjukkan bukti transfer ke kasir.');
        }

        // ============================================================
        // Counter payment (Bayar di Kasir) - cannot be confirmed by customer
        // Staff will mark as paid from POS system
        // ============================================================
        if ($sale->payment_method === 'counter') {
            Log::warning('CustomerOrderController: Counter payment confirmation attempted - requires staff verification', [
                'sale_id' => $sale->id,
                'invoice' => $sale->invoice_number,
                'table_id' => $table->id,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran counter harus diverifikasi oleh staff kasir.',
                ], 403);
            }

            return redirect()->back()->with('error', 'Pembayaran counter harus diverifikasi oleh staff kasir. Silakan bayar di kasir terlebih dahulu.');
        }

        // For QRIS without Paywuz transaction (demo/fallback mode only)
        // Only allow if explicitly in demo mode (paywuz_transaction_id starts with DEMO-)
        if ($sale->payment_method === 'qris' && empty($sale->paywuz_transaction_id)) {
            Log::warning('CustomerOrderController: QRIS payment without transaction ID - blocked', [
                'sale_id' => $sale->id,
                'invoice' => $sale->invoice_number,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran QRIS tidak valid. Silakan coba lagi.',
                ], 400);
            }

            return redirect()->back()->with('error', 'Pembayaran QRIS tidak valid. Silakan coba lagi.');
        }

        // SECURITY: DEMO mode should require manual verification by staff
        // DO NOT auto-complete payments in demo mode - this prevents fake payments
        if (empty($sale->paywuz_transaction_id) || str_starts_with($sale->paywuz_transaction_id, 'DEMO-')) {
            Log::warning('CustomerOrderController: DEMO mode payment blocked - requires manual verification', [
                'sale_id' => $sale->id,
                'invoice' => $sale->invoice_number,
                'payment_method' => $sale->payment_method,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Demo mode - silakan verifikasi manual di kasir.',
                ], 403);
            }

            return redirect()->back()->with('error', 'Demo mode - silakan verifikasi manual di kasir.');
        }

        // Gateway belum melaporkan sukses (pending, atau inquiry gagal): jangan pernah menandai lunas dari sini.
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'status' => $sale->paywuz_status ?? 'pending',
                'message' => 'Pembayaran belum terkonfirmasi.',
            ]);
        }

        return redirect()->back()->with('info', 'Pembayaran belum terkonfirmasi. Silakan selesaikan pembayaran.');
    }

    public function success(string $tenantSlug, Table $table, Sale $sale)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');

        if ($table->tenant_id !== $tenant->id || $sale->table_id !== $table->id) {
            abort(404);
        }

        // SECURITY: Only allow success page if payment is actually paid
        // Redirect to payment page if not paid (prevents bypassing webhook)
        if ($sale->payment_status !== 'paid') {
            return redirect()->route('customer.order.payment', [
                'tenant' => $tenant->slug ?? $tenant->id,
                'table' => $table->id,
                'sale' => $sale->id,
            ])->with('error', 'Pembayaran belum terkonfirmasi. Silakan bayar terlebih dahulu.');
        }

        return view('customer.success', [
            'tenant' => $tenant,
            'table' => $table,
            'sale' => $sale,
        ]);
    }

    /**
     * Halaman status pesanan untuk pelanggan; muat ulang sendiri sampai pesanan selesai.
     */
    public function status(string $tenantSlug, Table $table, Sale $sale)
    {
        $tenant = Tenant::findBySlug($tenantSlug) ?? Tenant::findBySlugOrId($tenantSlug);

        abort_unless($tenant, 404, 'Tenant tidak ditemukan');

        if ($table->tenant_id !== $tenant->id || $sale->table_id !== $table->id) {
            abort(404);
        }

        $stage = match (true) {
            $sale->status === 'cancelled' => 'cancelled',
            $sale->kitchen_completed_at !== null || $sale->closed_at !== null => 'done',
            $sale->served_at !== null => 'ready',
            $sale->payment_status === 'paid' || $sale->payment_method === 'counter' => 'cooking',
            default => 'unpaid',
        };

        return view('customer.status', [
            'tenant' => $tenant,
            'table' => $table,
            'sale' => $sale,
            'stage' => $stage,
        ]);
    }
}

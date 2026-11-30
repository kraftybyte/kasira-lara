<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Plan;
use App\Services\PromotionEngine;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Layar pelanggan tanpa login: menampilkan keranjang kasir tertentu (cuplikan dari cache yang ditulis POS),
 * QR pembayaran saat QRIS, lalu "Terima kasih" setelah lunas.
 */
#[Layout('layouts.kitchen-display')]
class CustomerDisplay extends Component
{
    #[Locked]
    public int $tenantId;

    #[Locked]
    public int $userId;

    public function mount(string $tenant, string $token, int $user): void
    {
        $tenantModel = Tenant::findBySlug($tenant);
        $expected = $tenantModel ? TenantSetting::where('tenant_id', $tenantModel->id)->value('customer_display_token') : null;

        abort_unless($tenantModel && filled($expected) && hash_equals((string) $expected, $token), 404);
        abort_unless(Plan::allows($tenantModel, 'customer_display'), 404);

        $this->tenantId = (int) $tenantModel->id;
        $this->userId = $user;
    }

    public function render(): View
    {
        $tenant = Tenant::findOrFail($this->tenantId);
        $setting = TenantSetting::where('tenant_id', $this->tenantId)->first();
        $snapshot = Cache::get("customer-display:{$this->tenantId}:{$this->userId}", ['status' => 'idle', 'items' => []]);

        // Ucapan terima kasih hanya beberapa detik; kasir yang diam tidak memperbarui cuplikan, jadi dicek di sini juga
        if ($snapshot['status'] === 'paid' && time() - (int) ($snapshot['paid']['at'] ?? 0) > 15) {
            $snapshot['status'] = 'idle';
        }

        $images = Product::query()
            ->whereIn('id', array_column($snapshot['items'], 'product_id'))
            ->whereNotNull('image')
            ->pluck('image', 'id')
            ->map(fn (string $path) => Storage::disk('public')->url($path));

        // Promo untuk layar sambutan; cukup disegarkan tiap menit, layar ini polling tiap 2 detik
        $promos = Cache::remember("customer-display-promos:{$this->tenantId}", 60, function () use ($tenant): array {
            $engine = new PromotionEngine($tenant);

            return $engine->activeOrderPromos()->merge($engine->activeItemPromos())->pluck('name')->all();
        });

        return view('livewire.customer-display', [
            'tenant' => $tenant,
            'storeName' => filled($setting?->store_name) ? $setting->store_name : $tenant->name,
            'logoUrl' => ($logo = $setting?->logoPath()) ? Storage::disk('public')->url($logo) : null,
            'snapshot' => $snapshot,
            'images' => $images,
            'promos' => $promos,
        ])->title('Layar Pelanggan '.$tenant->name);
    }
}

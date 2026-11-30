<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Models\TenantSetting;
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

        return view('livewire.customer-display', [
            'tenant' => $tenant,
            'storeName' => filled($setting?->store_name) ? $setting->store_name : $tenant->name,
            'logoUrl' => filled($setting?->logo) ? Storage::disk('public')->url($setting->logo) : null,
            'snapshot' => $snapshot,
        ])->title('Layar Pelanggan '.$tenant->name);
    }
}

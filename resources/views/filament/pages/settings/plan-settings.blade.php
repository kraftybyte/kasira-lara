<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500">Perubahan langsung berlaku untuk halaman Langganan, batas, dan kunci fitur semua tenant. Nilai bawaan ada di <code>config/plans.php</code>.</p>
            <x-filament::button wire:click="save" color="primary">
                <span wire:loading.remove wire:target="save">Simpan</span>
                <span wire:loading wire:target="save">Menyimpan...</span>
            </x-filament::button>
        </div>

        <div class="space-y-6">
            {{ $this->form }}
        </div>
    </div>
</x-filament-panels::page>

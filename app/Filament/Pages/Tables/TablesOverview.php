<?php

namespace App\Filament\Pages\Tables;

use App\Models\Reservation;
use App\Models\Sale;
use App\Models\Table;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;

class TablesOverview extends Page
{
    protected static ?string $title = 'Meja';

    protected static ?string $slug = 'tables-overview';

    protected string $view = 'filament.pages.tables-overview';

    protected static bool $shouldRegisterNavigation = true;

    protected static ?int $navigationSort = 3;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-table-cells';

    public ?int $focusedTableId = null;

    public function mount(): void
    {
        $tableId = request()->query('table');
        if ($tableId) {
            $this->focusedTableId = (int) $tableId;
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Bawaan: super_admin, owner, kepala_toko. Peran lain (mis. cashier) lewat izin "View:TablesOverview" di halaman Akses
        return $user->hasAnyRole(['super_admin', 'owner', 'kepala_toko']) || $user->can('View:TablesOverview');
    }

    #[Computed]
    public function tables(): Collection
    {
        $tenant = filament()->getTenant();

        if (! $tenant) {
            return collect();
        }

        return Table::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Cached computed property for table IDs with active orders
     * Used by availableTables, activeTables, and reservedTables to avoid duplicate queries
     */
    #[Computed]
    public function tableIdsWithActiveOrders(): array
    {
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return [];
        }

        return Sale::where('tenant_id', $tenant->id)
            ->whereNotNull('table_id')
            ->whereNull('closed_at')
            ->whereNotIn('status', ['cancelled'])
            ->pluck('table_id')
            ->unique()
            ->toArray();
    }

    #[Computed]
    public function availableTables(): Collection
    {
        // Available = status is 'available' AND NO active orders
        // MEJA HANYA MUNCUL DI SATU KATEGORI
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return collect();
        }

        // Available = status='available' AND NO active orders
        return $this->tables->filter(function ($table) {
            return $table->status === 'available'
                && ! in_array($table->id, $this->tableIdsWithActiveOrders);
        });
    }

    #[Computed]
    public function activeTables(): Collection
    {
        // Active = HAS active orders (pending/open/completed with closed_at=null)
        // MEJA DIKUNCI sampai kasir close
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return collect();
        }

        // Active if: has active orders (regardless of table.status)
        return $this->tables->filter(function ($table) {
            return in_array($table->id, $this->tableIdsWithActiveOrders);
        });
    }

    #[Computed]
    public function reservedTables(): Collection
    {
        // Reserved = status='reserved' AND NO active orders
        // Dipesan tapi belum ada yang duduk
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return collect();
        }

        // Reserved = status='reserved' AND NO active orders
        return $this->tables->filter(function ($table) {
            return $table->status === 'reserved'
                && ! in_array($table->id, $this->tableIdsWithActiveOrders);
        });
    }

    #[Computed]
    public function todayReservations(): Collection
    {
        $tenant = filament()->getTenant();

        if (! $tenant) {
            return collect();
        }

        return Reservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('reservation_date', $tenant->now()->toDateString())
            ->whereIn('status', ['pending', 'confirmed'])
            ->with('table')
            ->orderBy('reservation_time')
            ->get();
    }

    #[Computed]
    public function upcomingReservations(): Collection
    {
        $tenant = filament()->getTenant();

        if (! $tenant) {
            return collect();
        }

        return Reservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('reservation_date', '>', $tenant->now()->toDateString())
            ->whereIn('status', ['pending', 'confirmed'])
            ->with('table')
            ->orderBy('reservation_date')
            ->orderBy('reservation_time')
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function tableOrders(): Collection
    {
        $tenant = filament()->getTenant();

        if (! $tenant) {
            return collect();
        }

        // Get ALL orders for this tenant with valid table_id - EXCLUDE closed sales
        return Sale::query()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('table_id')
            ->whereNull('closed_at')  // Only show non-closed orders
            ->with(['table', 'items'])
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('table_id');
    }

    /**
     * Bill atas nama (tanpa meja): tampil seperti meja sementara sampai dibayar atau ditutup.
     * Tidak diberi closed_at saat dibayar: papan dapur menyaring closed_at, tiketnya harus tetap tampil sampai selesai dimasak.
     *
     * @return Collection<int, Sale>
     */
    #[Computed]
    public function namedBills(): Collection
    {
        return Sale::query()
            ->where('tenant_id', (int) filament()->getTenant()?->getKey())
            ->whereNull('table_id')
            ->where('status', 'open')
            ->whereNull('closed_at')
            ->withCount('items')
            ->orderBy('created_at')
            ->get();
    }

    public function closeBill(int $saleId): void
    {
        Sale::query()
            ->where('tenant_id', (int) filament()->getTenant()?->getKey())
            ->whereNull('table_id')
            ->where('status', 'open')
            ->whereKey($saleId)
            ->update(['closed_at' => now()]);

        unset($this->namedBills);

        Notification::make()
            ->title('Bill ditutup')
            ->success()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | MARK AS SERVED
    |--------------------------------------------------------------------------
    */

    public function markAsServed(int $saleId): void
    {
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return;
        }

        // SECURITY: Add tenant scoping to prevent cross-tenant access
        $sale = Sale::where('id', $saleId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if ($sale) {
            $sale->markAsServed();
            unset($this->tableOrders);
        }
    }

    public function markAsUnserved(int $saleId): void
    {
        $tenant = filament()->getTenant();
        if (! $tenant) {
            return;
        }

        // SECURITY: Add tenant scoping to prevent cross-tenant access
        $sale = Sale::where('id', $saleId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if ($sale) {
            $sale->markAsUnserved();
            unset($this->tableOrders);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RESERVATION ACTIONS
    |--------------------------------------------------------------------------
    */

    public function seatReservation(int $reservationId): void
    {
        $customerName = null;
        $tableName = null;
        $tenantId = filament()->getTenant()?->id;

        DB::transaction(function () use ($reservationId, $tenantId, &$customerName, &$tableName) {
            // Lock reservation and table for update to prevent race conditions
            $reservation = Reservation::where('id', $reservationId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if (! $reservation) {
                return;
            }

            // Lock table if exists
            if ($reservation->table_id) {
                $table = Table::where('id', $reservation->table_id)
                    ->lockForUpdate()
                    ->first();

                if ($table && $table->status === 'available') {
                    $table->update(['status' => 'active']);
                    $tableName = $table->name;
                }
            }

            // Update reservation status
            $reservation->update(['status' => 'seated']);
            $customerName = $reservation->customer_name;
        });

        unset($this->todayReservations);

        Notification::make()
            ->title('Tamu ditempatkan')
            ->body("{$customerName} sudah di tempatkan di meja {$tableName}.")
            ->success()
            ->send();
    }

    public function confirmReservation(int $reservationId): void
    {
        $reservation = Reservation::where('tenant_id', filament()->getTenant()?->id)->find($reservationId);

        if (! $reservation) {
            return;
        }

        $reservation->update(['status' => 'confirmed']);

        unset($this->todayReservations);

        Notification::make()
            ->title('Reservasi dikonfirmasi')
            ->body("Reservasi untuk {$reservation->customer_name} sudah dikonfirmasi.")
            ->success()
            ->send();
    }

    public function cancelReservation(int $reservationId): void
    {
        $reservation = Reservation::where('tenant_id', filament()->getTenant()?->id)->find($reservationId);

        if (! $reservation) {
            return;
        }

        $reservation->update(['status' => 'cancelled']);

        unset($this->todayReservations);

        Notification::make()
            ->title('Reservasi dibatalkan')
            ->body("Reservasi untuk {$reservation->customer_name} sudah dibatalkan.")
            ->warning()
            ->send();
    }

    /*
    |--------------------------------------------------------------------------
    | CLOSE TABLE CONFIRMATION
    |--------------------------------------------------------------------------
    */

    public bool $showCloseTableConfirm = false;

    public ?int $pendingCloseTableId = null;

    public ?string $pendingCloseTableName = null;

    public ?int $pendingCloseBillId = null;

    public function requestCloseTable(int $tableId, string $tableName): void
    {
        $this->showCloseTableConfirm = true;
        $this->pendingCloseTableId = $tableId;
        $this->pendingCloseTableName = $tableName;
    }

    /** Bill atas nama memakai modal konfirmasi yang sama dengan meja. */
    public function requestCloseBill(int $saleId, string $name): void
    {
        $this->showCloseTableConfirm = true;
        $this->pendingCloseBillId = $saleId;
        $this->pendingCloseTableName = $name;
    }

    public function confirmCloseTable(): void
    {
        if ($this->pendingCloseBillId) {
            $this->closeBill($this->pendingCloseBillId);
        } elseif ($this->pendingCloseTableId) {
            $this->closeTable($this->pendingCloseTableId);
        }

        $this->cancelCloseTable();
    }

    public function cancelCloseTable(): void
    {
        $this->showCloseTableConfirm = false;
        $this->pendingCloseTableId = null;
        $this->pendingCloseBillId = null;
        $this->pendingCloseTableName = null;
    }

    /*
    |--------------------------------------------------------------------------
    | CLOSE TABLE
    |--------------------------------------------------------------------------
    */

    public function closeTable(int $tableId): void
    {
        $tenantId = filament()->getTenant()?->id;
        $tableName = Table::where('tenant_id', $tenantId)->find($tableId)?->name;

        try {
            // Lock table and all its sales in ONE atomic operation to prevent race conditions
            DB::transaction(function () use ($tableId, $tenantId) {
                // Lock the table row (hanya meja milik tenant ini)
                $table = Table::where('id', $tableId)->where('tenant_id', $tenantId)->lockForUpdate()->first();

                if (! $table) {
                    return;
                }

                // SECURITY: Add tenant_id scoping to prevent cross-tenant data leak
                // Get all non-cancelled, non-closed sales for this table within same tenant
                $sales = Sale::where('table_id', $tableId)
                    ->where('tenant_id', $table->tenant_id)
                    ->whereNull('closed_at')
                    ->where('status', '!=', 'cancelled')
                    ->lockForUpdate()
                    ->get();

                // Mark all sales as closed (preserve for historical records)
                if ($sales->isNotEmpty()) {
                    $sales->each(function ($sale) {
                        $sale->update(['closed_at' => now()]);
                    });
                }

                // Always reset table status to available
                // This handles edge cases where table shows as active but has no sales
                $table->update(['status' => 'available']);
            });

            Notification::make()
                ->title('Bill ditutup')
                ->body("Meja {$tableName} sudah bersih, siap untuk pelanggan baru.")
                ->success()
                ->send();

            // Dispatch browser event to reload page
            $this->dispatch('reload-page');

        } catch (QueryException $e) {
            // Handle lock timeout or deadlock
            if (str_contains($e->getMessage(), 'Deadlock') || str_contains($e->getMessage(), 'Lock wait')) {
                Notification::make()
                    ->title('Gagal menutup meja')
                    ->body('Meja sedang digunakan proses lain. Silakan coba lagi.')
                    ->danger()
                    ->send();
            } else {
                Notification::make()
                    ->title('Gagal menutup meja')
                    ->body('Terjadi kesalahan: '.$e->getMessage())
                    ->danger()
                    ->send();
            }
        }
    }
}

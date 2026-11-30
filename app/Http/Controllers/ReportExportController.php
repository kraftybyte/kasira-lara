<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Plan;
use App\Services\ReceiptText;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportExportController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | SALES EXPORT
    |--------------------------------------------------------------------------
    */

    public function salesPdf(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);

        [$startDate, $endDate] = $this->dateRange($request, $tenantModel);
        $statusFilter = $request->query('statusFilter');

        $sales = $this->getSalesQuery($tenantModel, $startDate, $endDate, $statusFilter)
            ->with(['customer', 'user', 'table'])
            ->get()
            ->sortBy('created_at')
            ->values();

        $byPayment = $sales->groupBy(fn (Sale $sale) => (string) $sale->payment_method)
            ->map(fn ($group, $method) => ['label' => ReceiptText::methodLabel($method), 'count' => $group->count(), 'amount' => (float) $group->sum('grand_total')])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return $this->pdfResponse('reports.sales-pdf', [
            'title' => 'Laporan Penjualan',
            'period' => $this->periodLabel($startDate, $endDate),
            'statusLabel' => match ($statusFilter) {
                'cancelled' => 'dibatalkan', 'pending' => 'menunggu pembayaran', default => null
            },
            'sales' => $sales,
            'stats' => [
                'totalRevenue' => (float) $sales->sum('grand_total'),
                'totalTax' => (float) $sales->sum('tax'),
                'totalSales' => $sales->count(),
                'averageTransaction' => $sales->count() > 0 ? (float) $sales->sum('grand_total') / $sales->count() : 0,
                'salesByPayment' => $byPayment,
            ],
        ], $tenantModel, 'laporan-penjualan-'.$startDate.'-'.$endDate.'.pdf', 'landscape');
    }

    public function ingredientsPdf(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);
        $ingredients = $this->ingredientsQuery($tenantModel, (string) $request->query('searchIngredient', ''))->get();

        return $this->pdfResponse('reports.ingredients-stock-pdf', [
            'title' => 'Laporan Stok Bahan Baku',
            'period' => 'Posisi stok per '.$tenantModel->now()->translatedFormat('d F Y H:i'),
            'ingredients' => $ingredients,
            'stockValue' => (float) $ingredients->sum(fn (Ingredient $i) => (float) $i->stock * (float) $i->cost_price),
            'lowCount' => $ingredients->filter(fn (Ingredient $i) => (float) $i->stock > 0 && $i->minimum_stock && (float) $i->stock <= (float) $i->minimum_stock)->count(),
            'outCount' => $ingredients->filter(fn (Ingredient $i) => (float) $i->stock <= 0)->count(),
        ], $tenantModel, 'laporan-stok-bahan-'.$tenantModel->now()->format('Y-m-d').'.pdf');
    }

    public function ingredientsUsagePdf(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);
        [$startDate, $endDate] = $this->dateRange($request, $tenantModel);
        [$usage, $salesCount] = $this->ingredientUsage($tenantModel, $startDate, $endDate);

        return $this->pdfResponse('reports.ingredients-usage-pdf', [
            'title' => 'Laporan Penggunaan Bahan Baku',
            'period' => $this->periodLabel($startDate, $endDate),
            'usage' => $usage,
            'usageValue' => (float) array_sum(array_map(fn (array $i) => $i['used'] * $i['cost'], $usage)),
            'salesCount' => $salesCount,
        ], $tenantModel, 'laporan-penggunaan-bahan-'.$startDate.'-'.$endDate.'.pdf');
    }

    public function salesCsv(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);

        [$startDate, $endDate] = $this->dateRange($request, $tenantModel);
        $statusFilter = $request->query('statusFilter');

        $sales = $this->getSalesQuery($tenantModel, $startDate, $endDate, $statusFilter)
            ->with(['customer', 'user', 'table'])
            ->get();

        $filename = 'laporan-penjualan-'.$tenantModel->name.'-'.now()->format('Y-m-d-His').'.csv';

        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Invoice', 'Tanggal', 'Kasir', 'Customer', 'Meja',
            'Subtotal', 'Diskon', 'PPN', 'Total', 'Metode Bayar', 'Dibayar', 'Kembalian',
        ]);

        foreach ($sales as $sale) {
            fputcsv($handle, [
                (string) $sale->invoice_number,
                $sale->created_at->format('d/m/Y H:i'),
                $this->sanitizeUtf8($sale->user?->name ?? '-'),
                $this->sanitizeUtf8($sale->customer?->name ?? 'Walk-in'),
                $this->sanitizeUtf8($sale->table?->name ?? '-'),
                (string) number_format((float) $sale->subtotal, 0, ',', '.'),
                (string) number_format((float) $sale->discount, 0, ',', '.'),
                (string) number_format((float) $sale->tax, 0, ',', '.'),
                (string) number_format((float) $sale->grand_total, 0, ',', '.'),
                (string) $sale->payment_method,
                (string) number_format((float) $sale->paid_amount, 0, ',', '.'),
                (string) number_format((float) $sale->change_amount, 0, ',', '.'),
            ]);
        }

        return $this->csvResponse($handle, $filename);
    }

    /*
    |--------------------------------------------------------------------------
    | INGREDIENTS EXPORT
    |--------------------------------------------------------------------------
    */

    public function ingredientsCsv(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);

        $ingredients = $this->ingredientsQuery($tenantModel, (string) $request->query('searchIngredient', ''))->get();

        $filename = 'laporan-bahan-baku-'.$tenantModel->name.'-'.now()->format('Y-m-d-His').'.csv';

        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Nama Bahan', 'SKU', 'Supplier', 'Satuan', 'Stok',
            'Stok Minimum', 'Harga Beli', 'Total Nilai Stok', 'Status',
        ]);

        foreach ($ingredients as $ingredient) {
            $status = match (true) {
                (float) $ingredient->stock <= 0 => 'Habis',
                $ingredient->minimum_stock && (float) $ingredient->stock <= (float) $ingredient->minimum_stock => 'Rendah',
                default => 'Normal',
            };

            fputcsv($handle, [
                $this->sanitizeUtf8($ingredient->name),
                $this->sanitizeUtf8($ingredient->sku ?? '-'),
                $this->sanitizeUtf8($ingredient->supplier?->name ?? '-'),
                $this->sanitizeUtf8($ingredient->unit),
                (string) number_format((int) $ingredient->stock, 0, ',', '.'),
                $ingredient->minimum_stock ? (string) number_format((int) $ingredient->minimum_stock, 0, ',', '.') : '-',
                (string) number_format((float) $ingredient->cost_price, 0, ',', '.'),
                (string) number_format((int) $ingredient->stock * (float) $ingredient->cost_price, 0, ',', '.'),
                $status,
            ]);
        }

        return $this->csvResponse($handle, $filename);
    }

    public function ingredientsUsageCsv(Request $request, string $tenant): Response
    {
        $tenantModel = $this->resolveTenant($tenant);

        [$startDate, $endDate] = $this->dateRange($request, $tenantModel);

        [$usage] = $this->ingredientUsage($tenantModel, $startDate, $endDate);

        $filename = 'laporan-penggunaan-bahan-'.$tenantModel->name.'-'.now()->format('Y-m-d-His').'.csv';

        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Nama Bahan', 'Supplier', 'Satuan', 'Digunakan', 'Sisa Stok', 'Produk',
        ]);

        foreach ($usage as $item) {
            fputcsv($handle, [
                $this->sanitizeUtf8($item['name']),
                $this->sanitizeUtf8($item['supplier'] ?? '-'),
                $this->sanitizeUtf8($item['unit']),
                (string) number_format((int) $item['used'], 0, ',', '.'),
                (string) number_format((int) $item['stock'], 0, ',', '.'),
                $this->sanitizeUtf8(implode(', ', array_unique($item['products']))),
            ]);
        }

        return $this->csvResponse($handle, $filename);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    protected function ingredientsQuery(Tenant $tenant, string $search)
    {
        return Ingredient::query()
            ->with('supplier')
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name');
    }

    /**
     * Pemakaian bahan dari resep produk yang terjual (status completed) pada periode, terbanyak dulu.
     *
     * @return array{0: array<int, array{name: string, supplier: ?string, unit: string, stock: float, cost: float, used: float, products: array<int, string>}>, 1: int}
     */
    protected function ingredientUsage(Tenant $tenant, string $startDate, string $endDate): array
    {
        $saleIds = Sale::query()
            ->where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [$tenant->dayStart($startDate), $tenant->dayEnd($endDate)])
            ->where('status', 'completed')
            ->pluck('id');

        // Jumlah terjual per produk dalam satu query, lalu resep produk-produk itu dalam satu query lagi
        $qtyByProduct = SaleItem::whereIn('sale_id', $saleIds->isEmpty() ? [0] : $saleIds)
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) AS qty')
            ->pluck('qty', 'product_id');

        $usage = [];
        foreach (Product::with('ingredients.supplier')->whereIn('id', $qtyByProduct->keys())->get() as $product) {
            $totalQty = (float) $qtyByProduct[$product->id];

            foreach ($product->ingredients as $ingredient) {
                $used = (float) $ingredient->pivot->quantity * $totalQty;

                if (isset($usage[$ingredient->id])) {
                    $usage[$ingredient->id]['used'] += $used;
                    $usage[$ingredient->id]['products'][] = $product->name;
                } else {
                    $usage[$ingredient->id] = [
                        'name' => $ingredient->name,
                        'supplier' => $ingredient->supplier?->name,
                        'unit' => (string) $ingredient->unit,
                        'stock' => (float) $ingredient->stock,
                        'cost' => (float) $ingredient->cost_price,
                        'used' => $used,
                        'products' => [$product->name],
                    ];
                }
            }
        }

        usort($usage, fn ($a, $b) => $b['used'] <=> $a['used']);

        return [$usage, $saleIds->count()];
    }

    protected function periodLabel(string $startDate, string $endDate): string
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        return $start->isSameDay($end)
            ? $start->translatedFormat('d F Y')
            : $start->translatedFormat('d F Y').' sampai '.$end->translatedFormat('d F Y');
    }

    /**
     * PDF dengan kop toko dan nomor halaman; $data butuh title dan period.
     *
     * @param  array<string, mixed>  $data
     */
    protected function pdfResponse(string $view, array $data, Tenant $tenant, string $filename, string $orientation = 'portrait'): Response
    {
        $setting = TenantSetting::where('tenant_id', $tenant->id)->first();

        $pdf = Pdf::loadView($view, $data + [
            'tenant' => $tenant,
            'setting' => $setting,
            'storeName' => filled($setting?->store_name) ? $setting->store_name : $tenant->name,
            'timezone' => $tenant->timezone ?? config('app.timezone'),
            'printedAt' => $tenant->now()->translatedFormat('d F Y H:i'),
        ]);
        $pdf->setPaper('A4', $orientation);
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text($canvas->get_width() / 2 - 40, $canvas->get_height() - 30, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.5, [0.45, 0.45, 0.45]);
        $canvas->page_text(34, $canvas->get_height() - 30, $data['title'].' - '.($setting?->store_name ?: $tenant->name), $font, 7.5, [0.6, 0.6, 0.6]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function resolveTenant(string $tenant): Tenant
    {
        $tenantModel = Tenant::findBySlugOrId($tenant);

        abort_unless($tenantModel, 404, 'Tenant not found');
        abort_unless(auth()->user()?->canAccessTenant($tenantModel), 404);
        abort_unless(Plan::allows($tenantModel, 'exports'), 403, 'Ekspor laporan tidak termasuk paket langganan toko ini.');

        return $tenantModel;
    }

    /**
     * Date range from the query string, capped so one export cannot pull years of rows.
     *
     * @return array{0: string, 1: string}
     */
    protected function dateRange(Request $request, Tenant $tenant): array
    {
        $startDate = $request->query('startDate', $tenant->now()->format('Y-m-d'));
        $endDate = $request->query('endDate', $tenant->now()->format('Y-m-d'));

        abort_if(Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate), false) > 92, 422, 'Rentang tanggal maksimal 92 hari.');

        return [$startDate, $endDate];
    }

    protected function getSalesQuery(Tenant $tenant, string $startDate, string $endDate, ?string $statusFilter = null)
    {
        $query = Sale::query()
            ->where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [
                $tenant->dayStart($startDate),
                $tenant->dayEnd($endDate),
            ]);

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        } else {
            $query->where('status', 'completed');
        }

        return $query->orderByDesc('created_at');
    }

    protected function sanitizeUtf8(string $value): string
    {
        // Convert to UTF-8, replacing invalid sequences
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');

        // Remove any remaining invalid characters
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);

        return $value;
    }

    protected function csvResponse($handle, string $filename): Response
    {
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        // Sanitize content to ensure valid UTF-8
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');

        // Clean filename
        $cleanFilename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$cleanFilename.'"',
            'Content-Length' => strlen($content),
        ]);
    }
}

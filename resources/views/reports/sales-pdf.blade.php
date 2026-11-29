@extends('reports.pdf.layout')

@section('content')
    @php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); @endphp

    <table class="summary">
        <tr>
            <td style="width: 25%"><div class="label">Total penjualan</div><div class="value">{{ $rp($stats['totalRevenue']) }}</div></td>
            <td style="width: 25%"><div class="label">Transaksi</div><div class="value">{{ number_format($stats['totalSales'], 0, ',', '.') }}</div></td>
            <td style="width: 25%"><div class="label">Rata-rata per transaksi</div><div class="value">{{ $rp($stats['averageTransaction']) }}</div></td>
            <td style="width: 25%"><div class="label">PPN terkumpul</div><div class="value">{{ $rp($stats['totalTax']) }}</div></td>
        </tr>
    </table>

    @if($stats['salesByPayment'] !== [])
        <div class="section">Per metode pembayaran</div>
        <table class="data" style="width: 55%">
            <thead>
                <tr><th>Metode</th><th class="r">Transaksi</th><th class="r">Nominal</th><th class="r">Porsi</th></tr>
            </thead>
            <tbody>
                @foreach($stats['salesByPayment'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="r">{{ $row['count'] }}</td>
                        <td class="r">{{ $rp($row['amount']) }}</td>
                        <td class="r">{{ number_format($stats['totalRevenue'] > 0 ? $row['amount'] / $stats['totalRevenue'] * 100 : 0, 1, ',', '.') }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section">Daftar transaksi{{ $statusLabel ? ' ('.$statusLabel.')' : '' }}</div>
    @if($sales->isEmpty())
        <div class="empty">Tidak ada transaksi pada periode ini.</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th class="nowrap">Tanggal</th>
                    <th>Invoice</th>
                    <th>Kasir</th>
                    <th>Pelanggan / Meja</th>
                    <th>Metode</th>
                    <th class="r">Subtotal</th>
                    <th class="r">PPN</th>
                    <th class="r">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sales as $sale)
                    <tr>
                        <td class="nowrap">{{ $sale->created_at->setTimezone($timezone)->format('d/m/Y H:i') }}</td>
                        <td class="nowrap">{{ $sale->invoice_number }}</td>
                        <td>{{ $sale->user?->name ?? '-' }}</td>
                        <td>{{ $sale->customer?->name ?? $sale->customer_name ?? 'Umum' }}@if($sale->table) &middot; {{ $sale->table->name }}@endif</td>
                        <td>{{ \App\Services\ReceiptText::methodLabel((string) $sale->payment_method) }}</td>
                        <td class="r">{{ $rp($sale->subtotal) }}</td>
                        <td class="r">{{ $rp($sale->tax) }}</td>
                        <td class="r">{{ $rp($sale->grand_total) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="5">Total {{ $sales->count() }} transaksi</td>
                    <td class="r">{{ $rp($sales->sum('subtotal')) }}</td>
                    <td class="r">{{ $rp($sales->sum('tax')) }}</td>
                    <td class="r">{{ $rp($sales->sum('grand_total')) }}</td>
                </tr>
            </tbody>
        </table>
    @endif
@endsection

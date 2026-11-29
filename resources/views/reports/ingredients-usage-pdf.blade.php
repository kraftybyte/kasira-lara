@extends('reports.pdf.layout')

@section('content')
    @php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ','); @endphp

    <table class="summary">
        <tr>
            <td style="width: 33%"><div class="label">Jenis bahan terpakai</div><div class="value">{{ count($usage) }}</div></td>
            <td style="width: 33%"><div class="label">Nilai bahan terpakai</div><div class="value">{{ $rp($usageValue) }}</div></td>
            <td style="width: 34%"><div class="label">Transaksi selesai</div><div class="value">{{ number_format($salesCount, 0, ',', '.') }}</div></td>
        </tr>
    </table>

    <div class="section">Penggunaan bahan baku</div>
    @if($usage === [])
        <div class="empty">Tidak ada bahan terpakai pada periode ini (produk yang terjual belum punya resep bahan).</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Nama bahan</th>
                    <th>Supplier</th>
                    <th>Satuan</th>
                    <th class="r">Digunakan</th>
                    <th class="r">Nilai</th>
                    <th class="r">Sisa stok</th>
                    <th>Dipakai di produk</th>
                </tr>
            </thead>
            <tbody>
                @foreach($usage as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td>{{ $item['supplier'] ?? '-' }}</td>
                        <td>{{ $item['unit'] }}</td>
                        <td class="r">{{ $qty($item['used']) }}</td>
                        <td class="r">{{ $rp($item['used'] * $item['cost']) }}</td>
                        <td class="r">{{ $qty($item['stock']) }}</td>
                        <td>{{ implode(', ', array_unique($item['products'])) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="4">Total</td>
                    <td class="r">{{ $rp($usageValue) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
    @endif
@endsection

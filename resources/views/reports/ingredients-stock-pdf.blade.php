@extends('reports.pdf.layout')

@section('content')
    @php $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.'); $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ','); @endphp

    <table class="summary">
        <tr>
            <td style="width: 25%"><div class="label">Jenis bahan</div><div class="value">{{ $ingredients->count() }}</div></td>
            <td style="width: 25%"><div class="label">Nilai stok</div><div class="value">{{ $rp($stockValue) }}</div></td>
            <td style="width: 25%"><div class="label">Stok rendah</div><div class="value">{{ $lowCount }}</div></td>
            <td style="width: 25%"><div class="label">Habis</div><div class="value">{{ $outCount }}</div></td>
        </tr>
    </table>

    <div class="section">Daftar bahan baku</div>
    @if($ingredients->isEmpty())
        <div class="empty">Belum ada bahan baku aktif.</div>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Nama bahan</th>
                    <th>SKU</th>
                    <th>Supplier</th>
                    <th>Satuan</th>
                    <th class="r">Stok</th>
                    <th class="r">Minimum</th>
                    <th class="r">Harga beli</th>
                    <th class="r">Nilai stok</th>
                    <th class="c">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($ingredients as $ingredient)
                    @php
                        [$status, $tag] = match (true) {
                            (float) $ingredient->stock <= 0 => ['Habis', 'tag-danger'],
                            $ingredient->minimum_stock && (float) $ingredient->stock <= (float) $ingredient->minimum_stock => ['Rendah', 'tag-warn'],
                            default => ['Normal', 'tag-ok'],
                        };
                    @endphp
                    <tr>
                        <td>{{ $ingredient->name }}</td>
                        <td>{{ $ingredient->sku ?? '-' }}</td>
                        <td>{{ $ingredient->supplier?->name ?? '-' }}</td>
                        <td>{{ $ingredient->unit }}</td>
                        <td class="r">{{ $qty($ingredient->stock) }}</td>
                        <td class="r">{{ $ingredient->minimum_stock ? $qty($ingredient->minimum_stock) : '-' }}</td>
                        <td class="r">{{ $rp($ingredient->cost_price) }}</td>
                        <td class="r">{{ $rp((float) $ingredient->stock * (float) $ingredient->cost_price) }}</td>
                        <td class="c"><span class="tag {{ $tag }}">{{ $status }}</span></td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="7">Total {{ $ingredients->count() }} bahan</td>
                    <td class="r">{{ $rp($stockValue) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    @endif
@endsection

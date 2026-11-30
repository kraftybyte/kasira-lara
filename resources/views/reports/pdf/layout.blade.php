<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 30px 34px 50px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; margin: 0; }
        .hdr { width: 100%; border-bottom: 2px solid #EF4444; padding-bottom: 8px; margin-bottom: 12px; border-collapse: collapse; }
        .hdr td { vertical-align: top; padding: 0; }
        .store { font-size: 15px; font-weight: bold; color: #111827; }
        .muted { color: #6b7280; font-size: 8px; line-height: 1.4; }
        .title { font-size: 14px; font-weight: bold; color: #EF4444; text-align: right; }
        .period { text-align: right; font-size: 9px; color: #374151; margin-top: 2px; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px; }
        .summary td { background: #f9fafb; border: 1px solid #e5e7eb; padding: 8px 10px; }
        .summary .label { font-size: 7.5px; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; }
        .summary .value { font-size: 13px; font-weight: bold; color: #111827; margin-top: 3px; }
        .section { font-size: 10px; font-weight: bold; margin: 12px 0 5px; color: #111827; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #f3f4f6; color: #374151; font-size: 7.5px; text-transform: uppercase; letter-spacing: .4px; padding: 6px 7px; border-bottom: 1px solid #d1d5db; text-align: left; }
        table.data td { padding: 5px 7px; border-bottom: 1px solid #eef0f3; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #fafafa; }
        table.data tr.total td { font-weight: bold; border-top: 1.5px solid #9ca3af; border-bottom: 0; background: #f9fafb; }
        .r, table.data th.r { text-align: right; }
        .c, table.data th.c { text-align: center; }
        .nowrap { white-space: nowrap; }
        .tag { display: inline-block; padding: 1px 5px; border: 1px solid #d1d5db; border-radius: 3px; font-size: 7.5px; color: #374151; }
        .tag-danger { border-color: #fca5a5; color: #b91c1c; background: #fef2f2; }
        .tag-warn { border-color: #fcd34d; color: #92400e; background: #fffbeb; }
        .tag-ok { border-color: #a7f3d0; color: #065f46; background: #ecfdf5; }
        .empty { padding: 18px; text-align: center; color: #6b7280; border: 1px dashed #d1d5db; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <table class="hdr">
        <tr>
            <td style="width: 60%">
                @php $logoPath = filled($setting?->logo) ? storage_path('app/public/'.$setting->logo) : null; @endphp
                @if($logoPath && is_file($logoPath))
                    <img src="{{ $logoPath }}" alt="" style="height: 34px; margin-bottom: 4px">
                @endif
                <div class="store">{{ $storeName }}</div>
                <div class="muted">
                    @if(filled($setting?->address)){{ $setting->address }}<br>@endif
                    @if(filled($setting?->phone))Telp. {{ $setting->phone }}@endif
                </div>
            </td>
            <td style="width: 40%">
                <div class="title">{{ $title }}</div>
                <div class="period">{{ $period }}</div>
                <div class="muted" style="text-align: right">Dicetak {{ $printedAt }}</div>
            </td>
        </tr>
    </table>

    @yield('content')
</body>
</html>

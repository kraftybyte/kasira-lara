@php use App\Services\ReceiptText; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checker Dapur</title>
    <style>
        /* Lebar kertas {{ $size }} mm; 1 baris = {{ $size === 58 ? 32 : 48 }} kolom monospace */
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        .checker { width: {{ $size }}mm; margin: 0 auto; padding: 3mm; font: 10.5px/1.35 "Courier New", Courier, monospace; }
        .line { display: block; white-space: pre; min-height: 1.35em; }
        .big { font-size: 2em; font-weight: 700; line-height: 1.2; }
        .tall { font-weight: 700; transform: scaleY(1.6); transform-origin: left top; margin-bottom: .8em; }
        @media print { @page { size: {{ $size }}mm auto; margin: 0; } }
    </style>
</head>
<body @if (! request()->boolean('preview')) onload="window.print()" @endif>
    <div class="checker">
        @foreach ($lines as $line)
            @php $class = str_starts_with($line, ReceiptText::BIG) ? 'big' : (str_starts_with($line, ReceiptText::TALL) ? 'tall' : ''); @endphp
            <span class="line {{ $class }}">{{ str_replace([ReceiptText::BIG, ReceiptText::TALL], '', $line) }}</span>
        @endforeach
    </div>
</body>
</html>

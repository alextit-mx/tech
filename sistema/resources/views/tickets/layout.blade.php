<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>@yield('title') | {{ setting('business_name', 'Tech Computer') }}</title>
    <style>
        @page { size: {{ $width }}mm 200mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; color: #000; background: #fff; }
        body { width: {{ $width }}mm; font: {{ $width === 58 ? '11' : '12' }}px/1.4 Arial, sans-serif; }
        main { padding: {{ $width === 58 ? '2' : '3' }}mm; }
        h1, h2, p { margin: 0 0 4px; }
        h1 { font-size: 16px; }
        h2 { font-size: 13px; }
        header, footer, .qr { text-align: center; }
        section, footer { border-top: 1px dashed #000; margin-top: 8px; padding-top: 8px; }
        .logo { display: block; max-width: 80%; max-height: 20mm; margin: 0 auto 6px; object-fit: contain; }
        .logo-fallback { filter: grayscale(1) contrast(3); }
        .row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 3px 8px; margin-bottom: 3px; }
        .row > :first-child { min-width: 0; overflow-wrap: anywhere; }
        .amount { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .item { display: grid; grid-template-columns: minmax(0, 1fr) max-content; gap: 3px 8px; padding: 6px 0; break-inside: avoid; }
        .description, .details { grid-column: 1 / -1; overflow-wrap: anywhere; }
        .description { font-weight: bold; }
        .item .amount:last-child { text-align: right; }
        .details { font-size: 11px; }
        .total { font-size: 17px; font-weight: bold; border-top: 1px solid #000; padding-top: 6px; }
        .qr svg { display: block; width: 36mm; height: 36mm; margin: 4px auto; }
        .preserve { white-space: pre-line; overflow-wrap: anywhere; }
        .cancelled { border: 2px solid #000; padding: 4px; font-size: 16px; font-weight: bold; text-align: center; }
        @if ($width === 80)
        .description { grid-column: 1; }
        .item-total { grid-column: 2; grid-row: 1 / 3; align-self: center; }
        @endif
    </style>
    <style id="ticket-paper"></style>
</head>
<body data-ticket-width="{{ $width }}">
<main>
    <header>
        <img class="logo{{ $logo['custom'] ? '' : ' logo-fallback' }}" src="{{ $logo['url'] }}" alt="{{ setting('business_name', 'Tech Computer') }}" />
        <h1>{{ setting('business_name', 'Tech Computer') }}</h1>
        @foreach (['legal_name', 'rfc', 'address', 'phone'] as $key)
            @if (setting($key))<p class="preserve">{{ $key === 'rfc' ? 'RFC: ' : ($key === 'phone' ? 'Tel. ' : '') }}{{ setting($key) }}</p>@endif
        @endforeach
    </header>
    @yield('content')
    @if ($footer !== '')<footer class="preserve">{{ $footer }}</footer>@endif
</main>
<script>
    function fitTicketPaper() {
        const height = Math.ceil(document.querySelector('main').getBoundingClientRect().height * 25.4 / 96) + 1;
        document.getElementById('ticket-paper').textContent = '@page { size: {{ $width }}mm ' + height + 'mm; margin: 0; }';
    }
    window.addEventListener('load', fitTicketPaper);
    window.addEventListener('beforeprint', fitTicketPaper);
</script>
</body>
</html>

<style>
    .annex { page-break-before: always; }
    .annex-grid { width: 100%; table-layout: fixed; }
    .annex-grid > thead { display: table-header-group; }
    .annex-grid > thead > tr > td { padding: 0; }
    .annex-grid > tbody > tr { page-break-inside: avoid; }
    .annex-grid > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 4pt 8pt; }
    .annex-title { font-size: 11pt; color: #c8000f; margin: 0 0 3pt; }
    .annex-meta { font-size: 6.3pt; font-weight: normal; margin: 0 0 10pt; }
    .annex-card { border: .5pt solid #ddd; padding: 8pt; page-break-inside: avoid; overflow-wrap: break-word; }
    .annex-photo { height: 70pt; text-align: center; margin-bottom: 5pt; }
    .annex-photo img { max-width: 180pt; max-height: 70pt; }
    .annex-card h2 { font-size: 8pt; margin: 3pt 0; line-height: 1.3; }
    .annex-brand { color: #c8000f; font-weight: bold; font-size: 6pt; }
    .annex-code { font-size: 5.6pt; color: #666; margin: 2pt 0; }
    .annex-description { font-size: 6pt; margin: 5pt 0; }
    .annex-specs { width: 100%; table-layout: fixed; margin: 5pt 0; }
    .annex-specs td { font-size: 5.7pt; padding: 2pt 0; vertical-align: top; border-bottom: .3pt solid #eee; }
    .annex-specs td:first-child { width: 52%; color: #666; padding-right: 4pt; }
    .annex-quantity { margin-top: 5pt; font-weight: bold; font-size: 6.5pt; }
</style>
<div class="annex">
    <table class="annex-grid">
        <thead><tr><td colspan="2">
            @include('pdf.partials.top')
            <h1 class="annex-title">Anexo · Fichas de productos</h1>
            <p class="annex-meta">Folio: {{ $quote->folio }} · Fecha: {{ $quote->created_at->format('d/m/Y') }}</p>
        </td></tr></thead>
        <tbody>
            @foreach ($annexCards->chunk(2) as $row)
                <tr>
                    @foreach ($row as $card)
                        <td>
                            <div class="annex-card">
                                @if ($card['image'])<div class="annex-photo"><img src="{{ $card['image'] }}" alt="" /></div>@endif
                                @if ($card['brand'])<div class="annex-brand">{{ $card['brand'] }}</div>@endif
                                <h2>{{ $card['name'] }}</h2>
                                @if ($card['model'])<div class="annex-code">Modelo: {{ $card['model'] }}</div>@endif
                                @if ($card['sku'])<div class="annex-code">SKU: {{ $card['sku'] }}</div>@endif
                                @if ($card['description'])<p class="annex-description">{{ $card['description'] }}</p>@endif
                                @if ($card['specs']->isNotEmpty())
                                    <table class="annex-specs">
                                        @foreach ($card['specs'] as [$label, $value])
                                            <tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>
                                        @endforeach
                                    </table>
                                @endif
                                @if ($card['warranty'])<div>Garantía: {{ $card['warranty'] }}</div>@endif
                                <div class="annex-quantity">Cantidad cotizada: {{ $card['quantity'] }}</div>
                            </div>
                        </td>
                    @endforeach
                    @if ($row->count() === 1)<td></td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

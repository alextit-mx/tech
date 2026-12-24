@extends('layouts.site')
@section('title', 'Mi compra | Tech Computer')
@section('description', 'Consulta los detalles de tu compra y la vigencia de tus garantías.')
@push('head')
<meta name="robots" content="noindex, nofollow" />
<style>
    .purchase { max-width: 1040px; }
    .purchase .purchase-lines { display: grid; gap: 0; margin-top: 24px; }
    .purchase .purchase-line { display: flex; justify-content: space-between; gap: 20px; padding: 18px 0; border-bottom: 1px solid var(--line); }
    .purchase .purchase-line > :first-child { min-width: 0; overflow-wrap: anywhere; }
    .purchase .purchase-amount { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .purchase .purchase-total { font: 700 26px var(--display); }
    .purchase .purchase-piece { padding: 20px 0; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
    .purchase .purchase-piece h3 { margin: 0 0 8px; }
    .purchase .purchase-piece p { margin: 6px 0; }
    .purchase .purchase-state { display: inline-block; border: 1px solid currentColor; padding: 3px 10px; font-weight: 600; }
</style>
@endpush
@section('before')
<div class="backdrop" aria-hidden="true"></div>
@endsection
@section('content')
<main class="page shop">
    <div class="page-head">
        <p class="silk">COMPRA / {{ $folio }}</p>
        <h1>Tu compra, en detalle</h1>
        <p class="intro">Los detalles de tu compra y la garantía de cada pieza, en un solo lugar.</p>
    </div>
    <section class="purchase panel" aria-labelledby="purchase-title">
        <div class="core">
            <p class="silk">{{ $cancelled ? 'VENTA CANCELADA' : 'VENTA COMPLETADA' }}</p>
            <h2 id="purchase-title">{{ $folio }}</h2>
            <p class="muted">{{ $date->translatedFormat('j \d\e F \d\e Y · H:i') }} · Cliente: {{ $initials }}</p>
            @if ($cancelled)<p role="status">Esta venta fue cancelada. Las garantías asociadas están anuladas.</p>@endif
            <div class="purchase-lines" aria-label="Partidas de la venta">
                @foreach ($items as $item)
                    <div class="purchase-line"><span>{{ $item['quantity'] }} × {{ $item['description'] }}</span><strong class="purchase-amount">{{ money($item['total']) }}</strong></div>
                @endforeach
                <div class="purchase-line purchase-total"><span>Total</span><span class="purchase-amount">{{ money($total) }}</span></div>
            </div>
            <p class="muted">Pesos mexicanos · IVA incluido</p>
        </div>
    </section>
    <section class="purchase track-result panel" aria-labelledby="warranty-title">
        <div class="core">
            <p class="silk">SOPORTE / {{ $warrantyFolio ?? 'GARANTÍA' }}</p>
            <h2 id="warranty-title">La garantía de tus piezas</h2>
            @forelse ($pieces as $piece)
                <article class="purchase-piece">
                    <h3>{{ $piece['description'] }}</h3>
                    @if ($piece['serial'])<p class="muted">Serie: {{ $piece['serial'] }}</p>@endif
                    <p>{{ $piece['months'] }} meses · Vencimiento: {{ $piece['expires'] }}</p>
                    <span class="purchase-state">{{ $piece['status'] }}</span>
                </article>
            @empty
                <p>Comunícate con la tienda para consultar tu garantía.</p>
            @endforelse
            <a class="btn btn-primary" href="{{ route('tracking.warranty') }}">Consultar garantía</a>
            {{-- F3: colocar aquí el botón «Facturar mi compra» cuando exista el flujo de facturación. --}}
        </div>
    </section>
</main>
@endsection

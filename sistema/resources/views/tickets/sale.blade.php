@extends('tickets.layout')
@section('title', 'Ticket '.$sale->folio)
@section('content')
<section>
    <h2>VENTA {{ $sale->folio }}</h2>
    <p>{{ $sale->created_at->format('d/m/Y H:i') }}</p>
    <p>Vendedor: {{ $sale->user->name }}</p>
    <p>Cliente: {{ $sale->customer->name }}</p>
    @if ($sale->status === 'cancelled')<p class="cancelled">VENTA CANCELADA</p>@endif
</section>
<section aria-label="Partidas">
    @foreach ($sale->items as $item)
        <article class="item">
            <div class="description">{{ $item->description }}</div>
            <div>{{ $item->quantity }} × <span class="amount">${{ number_format((float) $item->unit_price, 2) }}</span></div>
            <strong class="amount item-total">${{ number_format((float) $item->total, 2) }}</strong>
            @if ($item->sku || $item->brand || $item->model)<div class="details">{{ implode(' · ', array_filter([$item->sku, $item->brand, $item->model])) }}</div>@endif
            @if ($item->warranty)<div class="details">Garantía: {{ $item->warranty }}</div>@endif
            @foreach ($item->serials ?? [] as $serial)
                @if ($serial)<div class="details">Serie: {{ $serial }}</div>@endif
            @endforeach
        </article>
    @endforeach
</section>
<section>
    @if ((float) $sale->discount > 0)<div class="row"><span>Descuento incluido</span><span class="amount">${{ number_format((float) $sale->discount, 2) }}</span></div>@endif
    <div class="row"><span>Subtotal</span><span class="amount">${{ number_format((float) $sale->subtotal, 2) }}</span></div>
    <div class="row"><span>IVA (16 %)</span><span class="amount">${{ number_format((float) $sale->tax, 2) }}</span></div>
    <div class="row total"><span>TOTAL</span><span class="amount">${{ number_format((float) $sale->total, 2) }}</span></div>
    <p>Pesos mexicanos · Precios con IVA</p>
</section>
<section aria-label="Pagos">
    <h2>Pagos</h2>
    @foreach ($sale->payments as $payment)
        <div class="row"><span>{{ $methods[$payment->method] }}</span><span class="amount">${{ number_format((float) $payment->amount, 2) }}</span></div>
        @if ($payment->reference)<p class="preserve">Referencia: {{ $payment->reference }}</p>@endif
        @if ($payment->method === 'cash')
            <div class="row"><span>Efectivo recibido</span><span class="amount">${{ number_format((float) $payment->received, 2) }}</span></div>
            <div class="row"><span>Cambio</span><span class="amount">${{ number_format((float) $payment->change, 2) }}</span></div>
        @endif
    @endforeach
</section>
<section class="qr">
    @if ($sale->warranty)<p>Garantía {{ $sale->warranty->folio }}</p>@endif
    <a href="{{ $publicUrl }}" aria-label="Consulta tu compra y garantía en línea">{!! $qr !!}</a>
    <p>Consulta tu compra y garantía en línea</p>
</section>
@endsection

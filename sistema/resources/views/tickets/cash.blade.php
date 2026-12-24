@extends('tickets.layout')
@section('title', 'Corte de caja #'.$session->id)
@section('content')
<section>
    <h2>CORTE DE CAJA #{{ $session->id }}</h2>
    <p>Vendedor: {{ $session->user->name }}</p>
    <p>Apertura: {{ $session->opened_at->format('d/m/Y H:i') }}</p>
    <p>Cierre: {{ $session->closed_at->format('d/m/Y H:i') }}</p>
</section>
<section>
    <div class="row"><span>Fondo inicial</span><span class="amount">${{ number_format((float) $session->opening_amount, 2) }}</span></div>
    <h2>Cobros por forma de pago</h2>
    @foreach ($methods as $method => $label)
        <div class="row"><span>{{ $label }}</span><span class="amount">${{ number_format($summary['payments'][$method], 2) }}</span></div>
    @endforeach
    <p>Incluye cobros originales de ventas canceladas; los reembolsos se restan abajo.</p>
</section>
<section>
    @foreach (['in' => 'Entradas', 'out' => 'Salidas', 'refund' => 'Reembolsos'] as $type => $label)
        <div class="row"><span>{{ $label }}</span><span class="amount">${{ number_format($summary[$type], 2) }}</span></div>
    @endforeach
    <div class="row"><strong>Efectivo esperado</strong><strong class="amount">${{ number_format((float) $session->expected_amount, 2) }}</strong></div>
    <div class="row"><span>Efectivo contado</span><span class="amount">${{ number_format((float) $session->counted_amount, 2) }}</span></div>
    <div class="row total"><span>Diferencia</span><span class="amount">${{ number_format((float) $session->difference, 2) }}</span></div>
    <p>Importes en MXN</p>
</section>
@if ($session->movements->isNotEmpty())
<section>
    <h2>Movimientos</h2>
    @foreach ($session->movements as $movement)
        <div class="row"><span>{{ ['in' => 'Entrada', 'out' => 'Salida', 'refund' => 'Reembolso', 'drawer' => 'Cajón'][$movement->type] }} · {{ $movement->created_at->format('H:i') }}</span><span class="amount">${{ number_format((float) $movement->amount, 2) }}</span></div>
        <p class="preserve">{{ $movement->reason }}</p>
    @endforeach
</section>
@endif
@if ($session->notes)<section class="preserve">{{ $session->notes }}</section>@endif
@endsection

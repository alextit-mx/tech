@extends('layouts.site')

@section('title', 'Cotización '.$quote->folio.' | Tech Computer')
@section('description', 'Cotización '.$quote->folio.' de Tech Computer.')

@push('head')
<meta name="robots" content="noindex" />
<style>
    .price-notice { margin-top: .6rem; }
    .checkout { margin-top: 2rem; display: grid; gap: 1rem; }
    .checkout h2 { margin: 0; }
    .checkout-step { padding: 1rem 1.1rem; border: 1px solid color-mix(in srgb, currentColor 14%, transparent); border-radius: 14px; }
    .checkout-step h3 { margin: 0 0 .6rem; font-size: 1.05rem; }
    .checkout-choices { display: grid; gap: .9rem; }
    .checkout-current { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin: 0 0 .4rem; font-weight: 600; }
    .link-btn { border: 0; background: none; color: inherit; text-decoration: underline; cursor: pointer; font: inherit; opacity: .8; }
    .ship-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem .8rem; margin: .4rem 0 .8rem; }
    .ship-grid label { display: grid; gap: .25rem; font-size: .85rem; }
    .ship-grid .span-2, .ship-place { grid-column: 1 / -1; }
    .ship-grid input, .ship-grid select { padding: .55rem .65rem; border-radius: 9px; border: 1px solid color-mix(in srgb, currentColor 22%, transparent); background: transparent; color: inherit; font: inherit; }
    .ship-grid select option { color: #111; }
    .ship-options { border: 0; padding: 0; margin: 0 0 .8rem; display: grid; gap: .45rem; }
    .ship-options legend { font-weight: 600; margin-bottom: .4rem; }
    .ship-option { display: flex; align-items: center; gap: .6rem; padding: .6rem .75rem; border-radius: 10px; border: 1px solid color-mix(in srgb, currentColor 16%, transparent); cursor: pointer; }
    .ship-option span { flex: 1; } .ship-option strong { white-space: nowrap; }
    .checkout-msg { padding: .6rem .8rem; border-radius: 10px; margin: 0; }
    .checkout-good { background: rgb(34 160 90 / .14); } .checkout-bad { background: rgb(220 50 50 / .14); } .checkout-wait { background: rgb(240 170 40 / .16); }
    .btn-pay { font-size: 1.05rem; }
    @media (max-width: 640px) { .ship-grid { grid-template-columns: 1fr; } }
</style>
@endpush

@push('scripts')
<script>
(() => {
    document.querySelector('[data-change-delivery]')?.addEventListener('click', () => {
        document.querySelector('[data-delivery-choices]').hidden = false;
    });
    const ship = document.querySelector('[data-ship-form]');
    if (!ship) return;
    const csrf = @json(csrf_token());
    const cp = ship.elements.postal_code, colonia = ship.elements.district;
    const place = ship.querySelector('[data-place]'), error = ship.querySelector('[data-ship-error]');
    const optionsForm = document.querySelector('[data-options-form]'), list = optionsForm.querySelector('[data-options]');
    const money = n => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(n);

    cp.addEventListener('input', async () => {
        cp.value = cp.value.replace(/\D/g, '').slice(0, 5);
        if (cp.value.length !== 5) return;
        place.textContent = 'Buscando tu código postal…';
        const response = await fetch(ship.dataset.cpUrl.replace('00000', cp.value), { headers: { Accept: 'application/json' } });
        const data = await response.json().catch(() => ({}));
        colonia.replaceChildren();
        if (!response.ok) { place.textContent = data.message || 'No encontramos ese código postal.'; colonia.append(new Option('—', '')); return; }
        place.textContent = `${data.city}, ${data.state_name}`;
        colonia.append(new Option('Elige tu colonia', ''));
        data.suburbs.forEach(name => colonia.append(new Option(name, name)));
        if (data.suburbs.length === 1) colonia.value = data.suburbs[0];
    });

    ship.addEventListener('submit', async event => {
        event.preventDefault();
        error.hidden = true;
        const button = ship.querySelector('button[type=submit]');
        button.disabled = true; button.textContent = 'Cotizando con las paqueterías…';
        try {
            const response = await fetch(ship.dataset.ratesUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(Object.fromEntries(new FormData(ship))),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'No pudimos cotizar el envío.');
            list.replaceChildren(...data.options.map((option, index) => {
                const label = document.createElement('label');
                label.className = 'ship-option';
                const radio = Object.assign(document.createElement('input'), { type: 'radio', name: 'option', value: option.id, checked: index === 0 });
                const text = document.createElement('span');
                text.textContent = `${option.carrier_name} · ${option.description}${option.days ? ` (${option.days})` : ''}`;
                const price = document.createElement('strong');
                price.textContent = option.free ? 'Gratis' : money(option.price);
                label.append(radio, text, price);
                return label;
            }));
            optionsForm.hidden = false;
            optionsForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (failure) {
            error.textContent = failure.message; error.hidden = false;
        } finally {
            button.disabled = false; button.textContent = 'Cotizar envío';
        }
    });
})();
</script>
@endpush

@section('before')
<div class="backdrop" aria-hidden="true"></div>
@endsection

@section('content')
<main class="page shop quote-page">
    <div class="page-head">
        <h1 class="folio">{{ $quote->folio }}</h1>
        <p class="quote-source">{{ \App\Models\Quote::SOURCES[$quote->source] ?? 'Cotización' }}</p>
        @if ($quote->build_name)<p class="lede">{{ $quote->build_name }}</p>@endif
        <p class="intro">Para {{ $quote->customer->name }} · vigente hasta el {{ $quote->valid_until->translatedFormat('j \d\e F \d\e Y') }}</p>
    </div>

    @if (session('created'))
        <div class="panel notice" data-clear-cart>
            <div class="core">
                <h2>¡Listo! Ya tenemos tu cotización.</h2>
                <p>Abajo eliges la entrega y puedes pagar en línea. Si prefieres, mándanos el folio por WhatsApp y te atendemos.</p>
                <div class="actions">
                    <a class="btn btn-primary" href="{{ $quote->businessWhatsappUrl() }}" target="_blank" rel="noopener">Enviar a Tech Computer por WhatsApp</a>
                    <a class="btn btn-ghost" href="{{ route('quotes.public.pdf', $quote->public_token) }}">Descargar PDF</a>
                    <a class="btn btn-ghost" href="{{ route('quotes.public.pdf.annex', $quote->public_token) }}">PDF con fichas técnicas</a>
                </div>
            </div>
        </div>
    @endif

    <div class="quote-table" role="table" aria-label="Partidas">
        <div class="qt-row qt-head" role="row"><span role="columnheader">Producto</span><span role="columnheader">Cant.</span><span role="columnheader">Precio</span><span role="columnheader">Importe</span></div>
        @foreach ($quote->items as $item)
            <div class="qt-row" role="row">
                <span role="cell">{{ $item->description }} @if ($item->sku)<small class="muted">{{ $item->sku }}</small>@endif</span>
                <span role="cell">{{ $item->quantity }}</span>
                <span role="cell">{{ $item->unit_price === null ? 'Por confirmar' : money($item->unit_price) }}</span>
                <span role="cell">{{ $item->line_total === null ? '—' : money($item->line_total) }}</span>
            </div>
        @endforeach
        @if ((float) $quote->discount > 0)
            <div class="qt-row qt-sum" role="row"><span role="cell">Descuento</span><span></span><span></span><span role="cell">−{{ money($quote->discount) }}</span></div>
        @endif
        <div class="qt-row qt-sum" role="row"><span role="cell">Subtotal</span><span></span><span></span><span role="cell">{{ money($quote->subtotal) }}</span></div>
        <div class="qt-row qt-sum" role="row"><span role="cell">IVA 16 %</span><span></span><span></span><span role="cell">{{ money($quote->tax) }}</span></div>
        <div class="qt-row qt-total" role="row"><span role="cell">{{ $quote->has_pending_prices ? 'Total parcial' : 'Total' }}</span><span></span><span></span><span role="cell">{{ money($quote->total) }}</span></div>
    </div>
    @if ($quote->has_pending_prices)
        <p class="muted small">Hay partidas por confirmar: te pasamos su precio del día por WhatsApp.</p>
    @endif
    <p class="muted small price-notice">Precios con IVA incluido. Precios sujetos a cambio sin previo aviso: esta cotización respeta sus precios hasta el
        {{ $quote->valid_until->translatedFormat('j \d\e F') }}. Existencias sujetas a disponibilidad.</p>
    @if ($quote->notes)
        <p class="muted">{{ $quote->notes }}</p>
    @endif

    {{-- Compra en línea: entrega y pago con Mercado Pago --}}
    @if ($quote->payment_status === 'paid')
        <div class="panel notice checkout-ok" id="pago">
            <div class="core">
                <h2>¡Pago recibido!</h2>
                <p>Gracias, {{ $quote->customer->name }}. Tu pedido {{ $quote->folio }} quedó pagado
                    @if (($quote->shipping['mode'] ?? null) === 'ship') y lo preparamos para enviarlo por {{ $quote->shipping['carrier_name'] ?? 'paquetería' }}; te mandamos la guía por WhatsApp.
                    @else ; te avisamos por WhatsApp cuando esté listo para recoger. @endif</p>
            </div>
        </div>
    @elseif ($canPayOnline && ! in_array($quote->status, ['rejected', 'cancelled'], true))
        <section class="checkout" aria-labelledby="checkout-title">
            <h2 id="checkout-title">Compra en línea</h2>
            @if ($returned === 'pendiente' || $quote->payment_status === 'pending')
                <p class="checkout-msg checkout-wait" role="status">Tu pago está en proceso (por ejemplo, OXXO o transferencia). En cuanto Mercado Pago lo confirme, esta página lo mostrará.</p>
            @elseif ($returned === 'error' || $quote->payment_status === 'rejected')
                <p class="checkout-msg checkout-bad" role="alert">El pago no se completó. Puedes intentarlo otra vez con otro medio de pago.</p>
            @endif
            @if (session('checkout'))<p class="checkout-msg checkout-good" role="status">{{ session('checkout') }}</p>@endif
            @if ($errors->any())<p class="checkout-msg checkout-bad" role="alert">{{ $errors->first() }}</p>@endif

            <div class="checkout-step" id="envio">
                <h3>1. Entrega</h3>
                @if ($quote->shipping)
                    <p class="checkout-current">
                        {{ ($quote->shipping['mode'] ?? null) === 'ship'
                            ? 'Envío '.($quote->shipping['carrier_name'] ?? '').' · '.($quote->shipping['description'] ?? '').' a '.($quote->shipping['address']['postal_code'] ?? '')
                            : 'Recoges en tienda (sin costo de envío).' }}
                        <button type="button" class="link-btn" data-change-delivery>Cambiar</button>
                    </p>
                @endif
                <div class="checkout-choices" @if ($quote->shipping) hidden @endif data-delivery-choices>
                    <form method="POST" action="{{ route('quotes.checkout.shipping', $quote->public_token) }}">
                        @csrf<input type="hidden" name="mode" value="pickup" />
                        <button type="submit" class="btn btn-ghost">Recoger en tienda (gratis)</button>
                    </form>
                    @if ($shippingEnabled)
                        <form class="ship-form" data-ship-form data-cp-url="{{ route('quotes.checkout.cp', [$quote->public_token, '00000']) }}"
                            data-rates-url="{{ route('quotes.checkout.rates', $quote->public_token) }}">
                            <p class="muted small">O te lo enviamos a domicilio:</p>
                            <div class="ship-grid">
                                <label>Código postal<input name="postal_code" inputmode="numeric" maxlength="5" autocomplete="postal-code" required /></label>
                                <label>Colonia<select name="district" required><option value="">Escribe tu código postal</option></select></label>
                                <p class="ship-place muted small" data-place></p>
                                <label class="span-2">Calle<input name="street" maxlength="150" autocomplete="address-line1" required /></label>
                                <label>Número<input name="number" maxlength="30" required /></label>
                                <label>Referencias<input name="reference" maxlength="200" placeholder="Entre calles, color de fachada…" /></label>
                                <label>Quién recibe<input name="name" maxlength="120" autocomplete="name" value="{{ $quote->customer->name }}" required /></label>
                                <label>Teléfono (10 dígitos)<input name="phone" inputmode="tel" maxlength="10" autocomplete="tel-national" value="{{ preg_replace('/\D/', '', (string) $quote->customer->phone) }}" required /></label>
                            </div>
                            <button type="submit" class="btn btn-primary">Cotizar envío</button>
                            <p class="checkout-msg checkout-bad" data-ship-error hidden role="alert"></p>
                        </form>
                        <form method="POST" action="{{ route('quotes.checkout.shipping', $quote->public_token) }}" data-options-form hidden>
                            @csrf<input type="hidden" name="mode" value="ship" />
                            <fieldset class="ship-options"><legend>Elige cómo te lo enviamos</legend><div data-options></div></fieldset>
                            <button type="submit" class="btn btn-primary">Usar este envío</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="checkout-step" id="pago">
                <h3>2. Pago</h3>
                @if ($blocker)
                    <p class="muted">{{ $blocker }}</p>
                @else
                    <form method="POST" action="{{ route('quotes.checkout.pay', $quote->public_token) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-pay">Pagar {{ money($quote->total) }} con Mercado Pago</button>
                    </form>
                    <p class="muted small">Pagas en la página segura de Mercado Pago: tarjeta de crédito o débito, meses sin intereses (según promociones), OXXO, transferencia o saldo de Mercado Pago.</p>
                @endif
            </div>
        </section>
    @endif

    @unless (session('created'))
        <div class="actions">
            <a class="btn btn-primary" href="{{ route('quotes.public.pdf', $quote->public_token) }}">Descargar PDF</a>
            <a class="btn btn-ghost" href="{{ route('quotes.public.pdf.annex', $quote->public_token) }}">PDF con fichas técnicas</a>
            <a class="btn btn-ghost" href="{{ $quote->businessWhatsappUrl() }}" target="_blank" rel="noopener">Hablar con Tech Computer</a>
        </div>
    @endunless
</main>
@endsection

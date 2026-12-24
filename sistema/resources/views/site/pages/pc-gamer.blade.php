@extends('layouts.site')

@section('title', 'PC Gamer en CDMX · Armadas y a tu medida | Tech Computer')
@section('description', 'PC gamer armadas y a tu medida, con envío a todo México. Cotiza tu equipo o visítanos en Plaza de la Tecnología, CDMX. Te ayudamos a elegir.')
@section('canonical', \App\Support\Seo::url('/pc-gamer'))
@section('body_class', 'pc-gamer-page')

@php
    $heroSizes = '(max-width: 640px) 865px, (max-width: 1050px) 1162px, (max-width: 1395px) 1621px, (max-width: 1907px) 116.2vw, (max-width: 2215px) 2215px, 100vw';
    $heroSrcsets = collect(['avif', 'webp'])->mapWithKeys(fn ($format) => [$format => collect([768, 1280, 1920, 2560])->map(fn ($width) => asset("img/pc-gamer-hero-{$width}.{$format}")." {$width}w")->implode(', ')])->all();
@endphp

@section('fonts')
<link rel="preload" as="image" type="image/avif" imagesrcset="{{ $heroSrcsets['avif'] }}" imagesizes="{{ $heroSizes }}" fetchpriority="high" />
<link rel="preload" href="{{ asset('fonts/pc-gamer/chakra-petch-700.woff2') }}" as="font" type="font/woff2" crossorigin />
@endsection

@push('head')
<meta name="robots" content="index,follow" />
@vite('resources/css/pc-gamer.css')
<noscript><link rel="stylesheet" href="{{ Vite::asset('resources/css/pc-gamer-fonts.css') }}" /></noscript>
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@endpush

@section('before')
<a class="gamer-skip" href="#pc-gamer">Ir al contenido</a>
<div class="backdrop" aria-hidden="true"></div>
@endsection

@section('content')
@php
    $whatsapp = setting('whatsapp', '525549114435');
    $address = setting('address', 'República de Uruguay 9, entrada 1, planta baja, locales 64 y 60, Centro, CDMX');
    $mapQuery = 'Plaza de la Tecnología '.$address;
@endphp
<main class="page shop gamer" id="pc-gamer" tabindex="-1">
    <nav class="crumbs" aria-label="Ruta">
        <a href="/">Inicio</a><span aria-current="page">PC Gamer</span>
    </nav>

    <section class="gamer-hero" aria-labelledby="gamer-title" data-gamer-hero data-motion="paused" data-fonts-url="{{ Vite::asset('resources/css/pc-gamer-fonts.css') }}">
        @include('site.partials.pc-gamer-hero-scene')
        <button class="gamer-motion" type="button" data-gamer-motion aria-pressed="false" hidden>
            <svg viewBox="0 0 20 20" aria-hidden="true"><path class="gamer-pause-icon" d="M7 5v10M13 5v10"/><path class="gamer-play-icon" d="m7 4 8 6-8 6Z"/></svg>
            <span>Pausar animación</span>
        </button>
        <div class="gamer-hero-copy">
            <p class="eyebrow">Tech Computer · CDMX / Todo México</p>
            <h1 id="gamer-title">PC Gamer armadas y a tu medida</h1>
            <p class="gamer-lede">Tu siguiente partida empieza con un equipo armado y probado, o con las piezas que tú elijas. Enviamos a todo México y te atendemos en Plaza de la Tecnología, CDMX.</p>
            <div class="actions">
                <a class="btn btn-primary" href="/tienda/pcs-armadas">Ver PCs armadas</a>
                <a class="btn btn-ghost" href="/arma-tu-pc">Arma la tuya</a>
            </div>
            <a class="gamer-advice" data-whats="Hola Tech Computer, quiero asesoría para elegir mi PC gamer" href="https://wa.me/{{ $whatsapp }}">Asesoría por WhatsApp <span aria-hidden="true">↗</span></a>
        </div>
    </section>
    {{-- Antes del primer pintado: la escena sube hasta el borde superior de la página y queda detrás del menú. --}}
    <script>
        (function () {
            var hero = document.querySelector("[data-gamer-hero]");
            if (hero) hero.style.setProperty("--hero-pull", Math.round(hero.getBoundingClientRect().top + window.scrollY) + "px");
        })();
    </script>
    <aside class="gamer-console" aria-label="Elige cómo empezar">
        <div class="gamer-console-top"><span class="silk">Tu próxima configuración</span><span class="gamer-led" aria-hidden="true"></span></div>
        <a href="#disponibles"><strong>Un equipo armado</strong><span>Compara piezas, precio y disponibilidad</span><b aria-hidden="true">↘</b></a>
        <a href="/arma-tu-pc"><strong>Cada pieza, a tu gusto</strong><span>Configura y cotiza en Arma tu PC</span><b aria-hidden="true">↗</b></a>
        <a href="#tienda-cdmx"><strong>De la tienda a tu setup</strong><span>Recoge en CDMX o cotiza tu envío</span><b aria-hidden="true">↘</b></a>
        <p>Cotización con folio y PDF <span aria-hidden="true">/</span> Precios con IVA</p>
    </aside>

    <section class="gamer-section" id="disponibles" aria-labelledby="available-title">
        <header class="gamer-section-head"><div><p class="eyebrow">Selección del catálogo</p><h2 id="available-title">Equipos disponibles</h2></div><a class="btn btn-ghost btn-sm" href="/tienda/pcs-armadas">Ver todas las PCs armadas <span aria-hidden="true">↗</span></a></header>
        <p class="gamer-note">Precio y disponibilidad del catálogo actual. El armado y las pruebas se coordinan al confirmar; la disponibilidad de piezas no es un plazo de envío.</p>
        @if ($budgets->isNotEmpty())
            <nav class="gamer-budgets" aria-label="PC gamer por presupuesto">
                <h3>Por presupuesto</h3>
                @foreach ($budgets as $budget)
                    <a href="{{ $budget['url'] }}">
                        @if ($budget['min'] === $budget['max']) {{ money($budget['min']) }}
                        @else {{ money($budget['min']) }} a {{ money($budget['max']) }} @endif
                        <small>{{ $budget['items']->count() }} {{ $budget['items']->count() === 1 ? 'equipo' : 'equipos' }}</small>
                    </a>
                @endforeach
            </nav>
        @endif
        @if ($items->isNotEmpty())
            <div class="gamer-grid">
                @foreach ($budgets as $budget)
                    @foreach ($budget['items'] as $item)
                        @include('site.partials.pc-gamer-card', ['budgetId' => $loop->first ? $budget['id'] : null])
                    @endforeach
                @endforeach
                @if ($items->whereNull('price')->isNotEmpty())
                    <h3 class="gamer-quote-heading">Precio por cotización</h3>
                    @foreach ($items->whereNull('price') as $item)
                        @include('site.partials.pc-gamer-card', ['budgetId' => null])
                    @endforeach
                @endif
            </div>
        @endif
        @if ($items->isEmpty())
            <div class="gamer-empty hud-panel"><h3>Vamos a armar la tuya</h3><p>Por ahora no hay equipos publicados en esta selección. Elige piezas en <a href="/arma-tu-pc">Arma tu PC</a> o <a href="/asesoria">pide asesoría para cotizar tu computadora gamer</a>.</p></div>
        @endif
    </section>

    <section class="gamer-section" aria-labelledby="resolution-title">
        <header class="gamer-section-head"><div><p class="eyebrow">Empieza por tu monitor</p><h2 id="resolution-title">¿1080p o 1440p?</h2></div><a class="gamer-text-link" href="/asesoria">Te ayudamos a elegir ↗</a></header>
        <div class="gamer-resolutions">
            <a class="hud-panel" href="{{ $resolutionSlugs->contains('gamer-1080p') ? '/equipos/gamer-1080p' : '/arma-tu-pc?uso=gaming1080' }}"><span class="gamer-resolution">1080p</span><h3>Para jugar en Full HD</h3><p>Un punto de partida para un monitor Full HD, equilibrando procesador y tarjeta de video según tus juegos.</p><span class="gamer-text-link">{{ $resolutionSlugs->contains('gamer-1080p') ? 'Ver equipo Gamer 1080p' : 'Armar para 1080p' }} ↗</span></a>
            <a class="hud-panel" href="{{ $resolutionSlugs->contains('gamer-1440p') ? '/equipos/gamer-1440p' : '/arma-tu-pc?uso=gaming1440' }}"><span class="gamer-resolution">1440p</span><h3>Para dar el salto a QHD</h3><p>Más resolución exige más a la GPU. Revisa la configuración y elige con tu monitor y ajustes gráficos en mente.</p><span class="gamer-text-link">{{ $resolutionSlugs->contains('gamer-1440p') ? 'Ver equipo Gamer 1440p' : 'Armar para 1440p' }} ↗</span></a>
        </div>
        @if ($resolutionSlugs->count() < 2)<p class="gamer-note">Si no hay un equipo publicado para esa resolución, puedes empezar una configuración a la medida.</p>@endif
    </section>

    <section class="gamer-section gamer-process" aria-labelledby="process-title">
        <div><p class="eyebrow">De la idea al equipo</p><h2 id="process-title">Así compras tu PC</h2><p>Primero cotizamos contigo. El costo y el tiempo de envío se confirman según tu destino y el equipo.</p><a class="gamer-text-link" href="/arma-tu-pc">Empezar mi configuración ↗</a></div>
        <ol>
            <li><h3>Elige o arma</h3><p>Revisa un equipo publicado o selecciona cada pieza en el configurador.</p></li>
            <li><h3>Recibe tu cotización</h3><p>Envía tu selección y obtén una cotización con folio y PDF.</p></li>
            <li><h3>Confirma con nosotros</h3><p>Acordamos los detalles del equipo y la entrega antes de continuar.</p></li>
            <li><h3>Armado y pruebas</h3><p>Coordinamos el armado y la revisión de tu configuración.</p></li>
            <li><h3>Entrega o envío</h3><p>Recoge en Plaza de la Tecnología, CDMX, o confirma tu envío a cualquier parte de México.</p></li>
        </ol>
    </section>

    <section class="gamer-section gamer-location hud-panel" id="tienda-cdmx" aria-labelledby="location-title">
        <div><p class="eyebrow">Plaza de la Tecnología</p><h2 id="location-title">Tu tienda en CDMX</h2><p>Tech Computer</p><address>{{ $address }}</address><a class="gamer-phone" href="tel:+{{ $whatsapp }}">{{ preg_replace('/^52(\d{2})(\d{4})(\d{4})$/', '$1 $2 $3', $whatsapp) }}</a><a class="gamer-text-link" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($mapQuery) }}" target="_blank" rel="noopener">Abrir en Google Maps ↗</a></div>
        <iframe title="Mapa de Tech Computer en Plaza de la Tecnología, CDMX" src="https://maps.google.com/maps?q={{ rawurlencode($mapQuery) }}&amp;z=17&amp;output=embed" width="640" height="360" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
    </section>

    <section class="gamer-section gamer-faq" aria-labelledby="faq-title">
        <div><p class="eyebrow">Antes de cotizar</p><h2 id="faq-title">Preguntas frecuentes</h2><p>¿No sabes por dónde empezar? Cuéntanos qué quieres jugar.</p><a class="btn btn-primary" data-whats="Hola Tech Computer, quiero asesoría para mi PC gamer" href="https://wa.me/{{ $whatsapp }}">Pedir asesoría por WhatsApp</a></div>
        <div class="gamer-answers">
            @foreach ($faqs as $faq)
                <details open><summary>{{ $faq['question'] }}</summary><p>{{ $faq['answer'] }} @if (isset($faq['url']))<a href="{{ $faq['url'] }}">{{ $faq['link'] }}</a>.@endif</p></details>
            @endforeach
        </div>
    </section>
</main>
@endsection

@push('scripts')
@vite('resources/js/site/pages/pc-gamer.js')
@endpush

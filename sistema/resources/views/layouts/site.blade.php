<!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<title>@yield('title', 'Tech Computer | PCs gamer, componentes y servicio técnico')</title>
<meta name="description" content="@yield('description', 'PCs gamer, componentes, periféricos, impresoras y consumibles, armado a la medida y servicio técnico en Plaza de la Tecnología, CDMX.')" />
<meta name="theme-color" content="#070608" />
<link rel="canonical" href="@yield('canonical', \App\Support\Seo::canonical(request()))" />
<meta property="og:type" content="@yield('og_type', 'website')" />
<meta property="og:site_name" content="Tech Computer" />
<meta property="og:locale" content="es_MX" />
<meta property="og:title" content="@yield('title', 'Tech Computer')" />
<meta property="og:description" content="@yield('description', 'PCs gamer y servicio técnico en Plaza de la Tecnología, CDMX.')" />
<meta property="og:image" content="@yield('og_image', \App\Support\Branding::siteLogoUrl())" />
<meta property="og:url" content="{{ \App\Support\Seo::canonical(request()) }}" />
<meta name="twitter:card" content="summary_large_image" />
<link rel="apple-touch-icon" sizes="180x180" href="{{ \App\Support\Branding::iconUrl(180) }}" />
<link rel="icon" type="image/png" href="{{ \App\Support\Branding::iconUrl(32) }}" />
@hasSection('fonts')
@yield('fonts')
@else
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600&family=Chakra+Petch:wght@500;600;700&display=swap" rel="stylesheet" />
@endif
<script>
    document.documentElement.classList.add("js");
    // Modo de color elegido (ATS, RGB, Frost, Amber), antes de pintar para que no parpadee.
    // ?modo=rgb en un enlace (campañas) manda sobre lo guardado.
    try {
        var m = new URLSearchParams(location.search).get("modo") || localStorage.getItem("tc-mode");
        if (["ats", "rgb", "frost", "amber"].indexOf(m) >= 0) document.documentElement.dataset.theme = m;
    } catch (e) {}
</script>
@vite('resources/js/site/main.js')
@stack('head')
</head>
<body class="@yield('body_class')">
@include('site.partials.christmas')
@yield('before')

@php
    $nav = ['/pc-gamer' => 'PC Gamer', '/tienda' => 'Tienda', '/arma-tu-pc' => 'Arma tu PC', '/servicio-tecnico' => 'Servicio técnico', '/asesoria' => 'Asesoría', '/contacto' => 'Contacto'];
    $whatsapp = setting('whatsapp', '525549114435');
@endphp
<header class="site-header">
    <a class="brand" href="/"><picture><source media="(max-width: 640px)" srcset="{{ \App\Support\Branding::headerLogoUrl(88) }}" /><img src="{{ \App\Support\Branding::headerLogoUrl(request()->is('arma-tu-pc') ? 88 : 120) }}" alt="Tech Computer, inicio" width="300" height="117" /></picture></a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="nav">Menú</button>
    <nav class="site-nav" id="nav" aria-label="Principal">
        @foreach ($nav as $href => $label)
            <a href="{{ $href }}" @if (request()->is(ltrim($href, '/').'*') || ($href === '/tienda' && request()->is('producto/*', 'buscar'))) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <a class="nav-search" href="/buscar">Buscar productos</a>
    </nav>
    <div class="header-tools">
        <form class="header-search" action="/buscar" role="search">
            <label class="sr-only" for="q">Buscar productos</label>
            <span class="mask" aria-hidden="true" style="--icon: url('https://unpkg.com/lucide-static@0.469.0/icons/search.svg')"></span>
            <input id="q" name="q" type="search" placeholder="Buscar productos" autocomplete="off" data-suggest value="{{ request()->is('buscar') ? request('q') : '' }}" />
        </form>
        <a class="cart-link" href="/carrito" aria-label="Mi cotización" title="Mi cotización">
            <span class="mask" style="--icon: url('https://unpkg.com/lucide-static@0.469.0/icons/shopping-cart.svg')"></span>
            <span class="cart-count" data-cart-count hidden>0</span>
        </a>
        <a class="btn btn-primary btn-sm btn-whats" data-whats="Hola Tech Computer" href="https://wa.me/{{ $whatsapp }}">
            WhatsApp
            <span class="ic"><span class="mask" style="--icon: url('https://cdn.jsdelivr.net/npm/simple-icons@13.21.0/icons/whatsapp.svg')"></span></span>
        </a>
    </div>
</header>

@yield('content')

@php
    // Publicidad: ni en el carrito ni en la cotización o la venta (ahí la persona ya está comprando).
    $adPages = request()->routeIs('home') ? ['all', 'home', 'shop']
        : (request()->is('tienda', 'tienda/*', 'producto/*', 'buscar', 'equipos/*') ? ['all', 'shop'] : ['all']);
    $ads = request()->is('carrito', 'cotizacion/*', 'venta/*') ? []
        : array_filter(\App\Models\Banner::forLayout(), fn ($ad) => in_array($ad['pages'], $adPages, true));
@endphp
@include('site.partials.ads-footer', ['ads' => array_values(array_filter($ads, fn ($ad) => $ad['placement'] === 'footer'))])

<footer class="site-footer">
    <div>
        <img src="{{ \App\Support\Branding::siteLogoUrl() }}" alt="Tech Computer" width="300" height="117" loading="lazy" />
        <p>PCs gamer, componentes, periféricos, impresoras y consumibles, armado a la medida y servicio técnico en Plaza de la Tecnología, Centro de la Ciudad de México.</p>
    </div>
    <nav aria-label="Sitio">
        @foreach ($nav as $href => $label)
            <a href="{{ $href }}">{{ $label }}</a>
        @endforeach
        <a href="/estado">Estado de mi equipo</a>
        <a href="/garantia">Consultar garantía</a>
    </nav>
    <div class="reach">
        <a data-whats="Hola Tech Computer" href="https://wa.me/{{ $whatsapp }}">WhatsApp {{ preg_replace('/^52(\d{2})(\d{4})(\d{4})$/', '$1 $2 $3', $whatsapp) }}</a>
        <a href="mailto:{{ setting('email', 'techcomputerlocal64@gmail.com') }}">{{ setting('email', 'techcomputerlocal64@gmail.com') }}</a>
        <span>{{ setting('address', 'República de Uruguay 9, entrada 1, planta baja, locales 64 y 60, Centro, CDMX') }}</span>
    </div>
    <div class="legal"><span>{{ setting('legal_name', 'Tech Computer ATS SA de CV') }}, RFC {{ setting('rfc', 'TCA240830IM3') }}</span><span>Precios en pesos con IVA incluido, sujetos a cambio sin previo aviso y a disponibilidad de existencias.</span>
        <a class="staff-access" href="{{ auth()->check() ? route('admin.dashboard') : route('login') }}">{{ auth()->check() ? 'Ir al portal' : 'Acceso del personal' }} <span aria-hidden="true">↗</span></a>
    </div>
</footer>

@if (\App\Services\Assistant\ChatAssistant::available() && ! request()->is('arma-tu-pc'))
<div class="assistant-dock">
{{-- Globo de pensamiento: sale de la cabeza del personaje y alterna frases (main.js) mientras el chat está cerrado. --}}
<div class="assistant-thought" data-assistant-thought aria-hidden="true">
    <span class="assistant-thought-dot is-small"></span>
    <span class="assistant-thought-dot is-big"></span>
    <button type="button" class="assistant-thought-cloud" data-assistant-open tabindex="-1"><i class="assistant-thought-online"></i><span data-assistant-thought-text>Chatea conmigo</span></button>
</div>
{{-- Avatar del asistente: la tarjeta de video con cara. Frente y espalda para girar en 3D; los ventiladores giran encima. --}}
<button class="assistant-fab assistant-avatar" type="button" data-assistant-open aria-haspopup="dialog" aria-controls="assistant" aria-expanded="false" aria-label="Abrir asistente IA">
    <span class="assistant-avatar-shadow" aria-hidden="true"></span>
    <span class="assistant-avatar-float" aria-hidden="true">
        <span class="assistant-avatar-tilt">
            <span class="assistant-avatar-spin">
                <span class="assistant-avatar-face is-front">
                    <img src="{{ asset('img/avatar/front.webp') }}" alt="" width="160" height="160" loading="lazy" decoding="async" />
                    <img class="assistant-avatar-fan is-a" src="{{ asset('img/avatar/fan-a.webp') }}" alt="" width="46" height="46" loading="lazy" decoding="async" />
                    <img class="assistant-avatar-fan is-b" src="{{ asset('img/avatar/fan-b.webp') }}" alt="" width="39" height="39" loading="lazy" decoding="async" />
                    <span class="assistant-avatar-eyes"></span>
                </span>
                <span class="assistant-avatar-face is-back"><img src="{{ asset('img/avatar/back.webp') }}" alt="" width="160" height="160" loading="lazy" decoding="async" /></span>
            </span>
        </span>
    </span>
</button>
</div>
{{-- El personaje ya no se minimiza (solo el chat): se limpia lo que guardaron versiones anteriores. --}}
<script>try { localStorage.removeItem("tc-assistant-collapsed"); sessionStorage.removeItem("tc-assistant-collapsed"); } catch (e) {}</script>
@endif
@include('site.partials.ads-popup', ['ads' => array_values(array_filter($ads, fn ($ad) => $ad['placement'] === 'popup'))])
<script>window.TC = { whatsapp: @json($whatsapp) };</script>
@stack('scripts')
</body>
</html>

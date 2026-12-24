@extends('layouts.site')

{{-- SEO: título ≤ 60 y descripción ≤ 160 caracteres para que Google no los corte. --}}
@section('title', 'PCs gamer y componentes en Plaza de la Tecnología CDMX')
@section('description', 'PCs gamer, componentes y armado a la medida en Plaza de la Tecnología, CDMX. Reparación y mantenimiento de PC. Arma tu PC en línea y cotiza por WhatsApp.')

@push('head')
{{-- Datos de la tienda para Google (ficha local, buscador del sitio). --}}
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'ComputerStore',
            '@id' => url('/').'#tienda',
            'name' => 'Tech Computer',
            'legalName' => setting('legal_name', 'Tech Computer ATS SA de CV'),
            'url' => url('/'),
            'logo' => asset('img/ats-computer.png'),
            'image' => asset('img/ats-computer.png'),
            'telephone' => '+52 55 4911 4435',
            'priceRange' => '$$',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'República de Uruguay 9, entrada 1, planta baja, locales 64 y 60 (Plaza de la Tecnología)',
                'addressLocality' => 'Centro, Ciudad de México',
                'addressRegion' => 'CDMX',
                'addressCountry' => 'MX',
            ],
            'areaServed' => 'MX',
            'description' => 'PCs gamer, componentes, armado a la medida, mantenimiento, reparación y asesoría en Plaza de la Tecnología, Centro de la Ciudad de México.',
        ],
        [
            '@type' => 'WebSite',
            '@id' => url('/').'#web',
            'url' => url('/'),
            'name' => 'Tech Computer',
            'inLanguage' => 'es-MX',
            'publisher' => ['@id' => url('/').'#tienda'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/buscar').'?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
<style>
    /* Conserva la geometría y oculta también hijos con visibility: visible. */
    .hero-slide:not(.is-active) { visibility: hidden; opacity: 0; pointer-events: none; }
</style>
<link rel="preload" as="image" href="/img/emblem-poster-390.webp" media="(max-width: 860px)" fetchpriority="high" />
<link rel="preload" as="image" href="/img/emblem-poster-1440.webp" media="(min-width: 861px)" fetchpriority="high" />
@endpush

@section('before')
<div class="backdrop" aria-hidden="true"></div>
<canvas id="scene" aria-hidden="true"></canvas>
<canvas class="emblem-poster" aria-hidden="true"></canvas>
<script>
    // El póster del render original aparece sin iniciar Three.js.
    (function () {
        var canvas = document.querySelector('.emblem-poster');
        var context = canvas.getContext('2d');
        if (!context) return;
        var image = new Image();
        function paint() {
            if (!image.complete || !image.naturalWidth) return;
            var w = window.innerWidth, h = window.innerHeight;
            canvas.width = w; canvas.height = h;
            var width = image.naturalWidth * h / image.naturalHeight;
            var x = (w - width) / 2;
            if (w > 860) x += Math.min(h * 0.4053, w * 0.2533) - h * 0.4053;
            context.drawImage(image, x, 0, width, h);
        }
        function resize() {
            var src = window.innerWidth > 860 ? '/img/emblem-poster-1440.webp' : '/img/emblem-poster-390.webp';
            if (image.getAttribute('src') === src) paint();
            else image.src = src;
        }
        image.onload = paint;
        window.addEventListener('resize', resize);
        resize();
    })();
</script>
<noscript><div class="emblem-poster emblem-poster-fallback" aria-hidden="true"></div></noscript>
@endsection

@section('content')
<main>
    @php
        $icon = fn (string $name, bool $brand = false) => '<span class="ic"><span class="mask" style="--icon: url(\''.($brand ? 'https://cdn.jsdelivr.net/npm/simple-icons@13.21.0/icons/' : 'https://unpkg.com/lucide-static@0.469.0/icons/').$name.'.svg\')"></span></span>';
        // Modos del hero: cada uno cambia el tema de la página (ver resources/css/modes.css).
        $modes = [
            ['mode' => 'rgb', 'tab' => 'RGB', 'post' => [['Iluminación', 'sincronizada', 'lightbulb'], ['Ventiladores', '3 × 120 mm', 'fan'], ['Controlador ARGB', 'conectado', 'circuit-board'], ['Modo armado', 'en línea', 'cpu']], 'final' => 'Modo RGB', 'summary' => 'Modo RGB 100 %: iluminación sincronizada, ventiladores 3 × 120 mm, controlador ARGB conectado y modo armado en línea.',
                'title' => ['Arma tu PC', 'en modo RGB.'], 'lede' => 'Elige cada pieza, mira cómo encaja en 3D y llévate tu cotización con folio al instante.',
                'cta' => ['Entrar al modo armado', '/arma-tu-pc', 'cpu'], 'alt' => ['Ver tarjetas de video', '/tienda/tarjetas-de-video', 'gamepad-2']],
            ['mode' => 'frost', 'tab' => 'Creador', 'post' => [['Núcleos', '16', 'cpu'], ['Memoria', '64 GB', 'memory-stick'], ['Enfriamiento', 'líquido', 'snowflake'], ['Render', 'acelerado', 'zap']], 'final' => 'Estación lista', 'summary' => 'Estación lista 100 %: 16 núcleos, memoria de 64 GB, enfriamiento líquido y render acelerado.',
                'title' => ['Tu PC para crear:', 'edición, 3D e IA.'], 'lede' => 'Estaciones con enfriamiento líquido y memoria de sobra para que el render no te detenga.',
                'cta' => ['PCs para creadores', '/arma-tu-pc?uso=create&presupuesto=alta', 'snowflake'], 'alt' => ['Pedir asesoría', '/asesoria', 'messages-square']],
            ['mode' => 'amber', 'tab' => 'Servicio', 'post' => [['Diagnóstico', 'completo', 'scan-line'], ['Temperaturas', 'en rango', 'thermometer'], ['Limpieza', 'hecha', 'sparkles'], ['Tu equipo', 'en buenas manos', 'shield-check']], 'final' => 'Servicio', 'summary' => 'Servicio 100 %: diagnóstico completo, temperaturas en rango, limpieza hecha y tu equipo en buenas manos.',
                'title' => ['¿Tu PC no enciende?', 'La revisamos hoy.'], 'lede' => 'Mantenimiento, reparación y actualizaciones en nuestro local de Plaza de la Tecnología.',
                'cta' => ['Servicio técnico', '/servicio-tecnico', 'wrench'], 'alt' => ['Mi equipo ya está aquí', '/estado', 'search']],
        ];
    @endphp
    <section class="hero" aria-roledescription="carrusel" aria-label="Modos de Tech Computer">
        <div class="hero-copy">
            <div class="hero-slides">
                <article class="hero-slide is-active" data-mode="ats" id="modo-ats" role="tabpanel" aria-roledescription="diapositiva" aria-label="1 de 4: ATS">
                    @include('site.partials.hero-assembly', [
                        'pieces' => [['Procesador', 'listo', 'cpu'], ['Tarjeta de video', 'lista', 'monitor'], ['Memoria RAM', 'lista', 'memory-stick'], ['Almacenamiento NVMe', 'listo', 'hard-drive']],
                        'final' => 'Tu próxima PC',
                        'summary' => 'Tu próxima PC 100 %: procesador listo, tarjeta de video lista, memoria RAM lista y almacenamiento NVMe listo.',
                    ])
                    <h1 class="hero-h">
                        <span class="line"><span>Tu próxima PC</span></span>
                        <span class="line"><span>se arma aquí.</span></span>
                    </h1>
                    <p class="lede">Equipos y componentes, armado a la medida, mantenimiento, reparación y asesoría en nuestro local de Plaza de la Tecnología.</p>
                    <div class="actions">
                        <a class="btn btn-primary" href="/arma-tu-pc">Arma tu PC {!! $icon('cpu') !!}</a>
                        <a class="btn btn-ghost" data-whats="Hola Tech Computer, quiero cotizar una PC gamer" href="https://wa.me/525549114435">Cotizar por WhatsApp {!! $icon('whatsapp', true) !!}</a>
                    </div>
                </article>
                @foreach ($modes as $i => $m)
                    <article class="hero-slide" data-mode="{{ $m['mode'] }}" id="modo-{{ $m['mode'] }}" role="tabpanel" aria-roledescription="diapositiva" aria-label="{{ $i + 2 }} de 4: {{ $m['tab'] }}" aria-hidden="true">
                        @include('site.partials.hero-assembly', ['pieces' => $m['post'], 'final' => $m['final'], 'summary' => $m['summary']])
                        <h2 class="hero-h">
                            <span class="line"><span>{{ $m['title'][0] }}</span></span>
                            <span class="line"><span>{{ $m['title'][1] }}</span></span>
                        </h2>
                        <p class="lede">{{ $m['lede'] }}</p>
                        <div class="actions">
                            <a class="btn btn-primary" href="{{ $m['cta'][1] }}" tabindex="-1">{{ $m['cta'][0] }} {!! $icon($m['cta'][2]) !!}</a>
                            <a class="btn btn-ghost" href="{{ $m['alt'][1] }}" tabindex="-1">{{ $m['alt'][0] }} {!! $icon($m['alt'][2]) !!}</a>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="hero-modes" role="tablist" aria-label="Elegir modo">
                @foreach ([['ats', 'ATS', 'Gamer'], ['rgb', 'RGB', 'Bestia'], ['frost', 'Frost', 'Creador'], ['amber', 'Amber', 'Servicio']] as $i => [$mode, $tab, $name])
                    <button type="button" class="hero-mode" role="tab" data-mode="{{ $mode }}" aria-controls="modo-{{ $mode }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}">
                        <span>{{ $tab }}</span><b>{{ $name }}</b><span class="dot" aria-hidden="true"></span><span class="bar" aria-hidden="true"></span>
                    </button>
                @endforeach
            </div>
            <button type="button" class="hero-pause" data-hero-pause aria-pressed="false" aria-label="Pausar o reanudar el cambio automático de modo"><i aria-hidden="true"></i><span>Pausar</span></button>
        </div>
    </section>

    <div class="storefront" id="que-hacemos">
        @include('site.partials.trust')

        <section class="store-section" id="tienda">
            <header class="rail-head"><div><p class="eyebrow">01 / Departamentos</p><h2>Departamentos</h2></div><a class="rail-all" href="/tienda">Explorar tienda ↗</a></header>
            @include('site.partials.departments')
        </section>

        @if ($immediate->isNotEmpty())
            @include('site.partials.rail', ['id' => 'inmediata', 'eyebrow' => '02 / Existencia en tienda · entrega inmediata', 'title' => 'Entrega inmediata', 'link' => '/buscar?q=&inmediata=1', 'items' => $immediate])
        @endif
        @if ($featured->isNotEmpty())
            @include('site.partials.rail', ['id' => 'destacados', 'eyebrow' => '03 / Piezas para tu siguiente nivel', 'title' => 'Destacados', 'link' => '/tienda', 'items' => $featured])
        @endif

        @if ($builds->isNotEmpty())
            <section class="store-section" id="equipos">
                <header class="rail-head"><div><p class="eyebrow">04 / Tu próximo equipo</p><h2>Equipos armados</h2></div><a class="rail-all" href="/tienda#equipos">Ver equipos ↗</a></header>
                <div class="b-grid">@foreach ($builds as $build) @include('site.partials.build-card') @endforeach</div>
            </section>
        @endif

        <section class="lab-cta hud-panel store-section">
            <div class="lab-schematic" aria-hidden="true">
                <span class="lab-core">{!! $icon('cpu') !!}</span>
                <span class="lab-node node-gpu">{!! $icon('monitor') !!}</span>
                <span class="lab-node node-ram">{!! $icon('memory-stick') !!}</span>
                <span class="lab-node node-drive">{!! $icon('hard-drive') !!}</span>
                <span class="lab-circuit"></span>
            </div>
            <div><p class="eyebrow">05 / Modo armado · en línea</p><h2>Tu PC, pieza por pieza.</h2><p>Elige componentes. Revisa compatibilidad. Cotiza tu armado. <a href="{{ route('site.pc-gamer') }}">Conoce nuestras PC gamer</a>.</p></div>
            <a class="btn btn-primary" href="/arma-tu-pc">Arma tu PC {!! $icon('cpu') !!}</a>
        </section>

        <section class="store-section" aria-labelledby="support-title">
            <header class="rail-head"><div><p class="eyebrow">06 / Soporte técnico en tienda</p><h2 id="support-title">Estamos para tu PC.</h2></div></header>
            <div class="support-grid">
                <article class="support-panel hud-panel">
                    {!! $icon('wrench') !!}<p class="eyebrow">Servicio técnico</p><h3>Que vuelva al juego.</h3><p>Diagnóstico, mantenimiento y reparación.</p>
                    <a class="btn btn-ghost" data-whats="Hola Tech Computer, necesito servicio técnico para mi equipo" href="https://wa.me/{{ setting('whatsapp', '525549114435') }}?text={{ urlencode('Hola Tech Computer, necesito servicio técnico para mi equipo') }}">Consultar servicio ↗</a>
                </article>
                <article class="support-panel hud-panel">
                    {!! $icon('messages-square') !!}<p class="eyebrow">Asesoría</p><h3>Elige con nosotros.</h3><p>Piezas y actualizaciones para lo que necesitas.</p>
                    <a class="btn btn-ghost" data-whats="Hola Tech Computer, quiero asesoría para elegir mi PC" href="https://wa.me/{{ setting('whatsapp', '525549114435') }}?text={{ urlencode('Hola Tech Computer, quiero asesoría para elegir mi PC') }}">Pedir asesoría ↗</a>
                </article>
            </div>
        </section>

        @php($address = setting('address', 'República de Uruguay 9, entrada 1, planta baja, locales 64 y 60, Centro, CDMX'))
        <section class="location-panel hud-panel store-section">
            <div><p class="eyebrow">07 / Punto de encuentro · CDMX</p><h2>Visítanos en la plaza.</h2><address>{{ $address }}</address></div>
            <div class="location-actions">
                <a class="btn btn-primary" href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($address) }}" target="_blank" rel="noopener">Abrir Google Maps {!! $icon('map-pin') !!}</a>
                <a class="btn btn-ghost" data-whats="Hola Tech Computer, quiero visitar su tienda" href="https://wa.me/{{ setting('whatsapp', '525549114435') }}">Escribir por WhatsApp</a>
            </div>
        </section>
    </div>
</main>
@endsection

@push('scripts')
    @vite('resources/js/site/pages/home.js')
@endpush

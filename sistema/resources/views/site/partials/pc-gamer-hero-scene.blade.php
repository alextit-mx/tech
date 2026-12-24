<div class="gamer-hero-media" aria-hidden="true">
    <div class="gamer-hero-frame">
        <div class="gamer-hero-drift">
            <div class="gamer-hero-color">
                <picture class="gamer-hero-picture">
                    <source type="image/avif" srcset="{{ $heroSrcsets['avif'] }}" sizes="{{ $heroSizes }}" />
                    <source type="image/webp" srcset="{{ $heroSrcsets['webp'] }}" sizes="{{ $heroSizes }}" />
                    <img src="{{ asset('img/pc-gamer-hero-1280.webp') }}" width="2061" height="763" alt="" fetchpriority="high" decoding="sync" />
                </picture>
                {{-- Humo volumétrico: capas de neblina que se desplazan (solo transform/opacity, sin filtros costosos). --}}
                <div class="gamer-fog gamer-fog-a"></div>
                <div class="gamer-fog gamer-fog-b"></div>
                <div class="gamer-fog gamer-fog-c"></div>
                {{-- El SVG comparte encuadre con la imagen (viewBox igual + slice = object-fit: cover): cada luz cae en su lugar. --}}
                <svg class="gamer-hero-effects" viewBox="0 0 2061 763" preserveAspectRatio="xMidYMid slice" fill="none" aria-hidden="true">
                    <defs>
                        <radialGradient id="gamer-fan-glow">
                            <stop stop-color="#fff0e8" stop-opacity=".8"/>
                            <stop offset=".36" stop-color="#ff3024" stop-opacity=".08"/>
                            <stop offset=".65" stop-color="#ff261c" stop-opacity=".6"/>
                            <stop offset="1" stop-color="#ff160a" stop-opacity="0"/>
                        </radialGradient>
                        <radialGradient id="gamer-mist-glow">
                            <stop stop-color="#ec2019" stop-opacity=".3"/>
                            <stop offset="1" stop-color="#ec2019" stop-opacity="0"/>
                        </radialGradient>
                        <radialGradient id="gamer-floor-glow">
                            <stop stop-color="#ff2a1c" stop-opacity=".55"/>
                            <stop offset=".55" stop-color="#ff1a10" stop-opacity=".18"/>
                            <stop offset="1" stop-color="#ff1a10" stop-opacity="0"/>
                        </radialGradient>
                        <linearGradient id="gamer-laser-glow" x1="0" y1="0" x2="1" y2="0">
                            <stop stop-color="#ff372a" stop-opacity="0"/>
                            <stop offset=".7" stop-color="#ff8c70"/>
                            <stop offset="1" stop-color="#fff5df"/>
                        </linearGradient>
                        <linearGradient id="gamer-ray" x1="0" y1="0" x2="0" y2="1">
                            <stop stop-color="#ff3a2c" stop-opacity=".22"/>
                            <stop offset=".55" stop-color="#ff2014" stop-opacity=".06"/>
                            <stop offset="1" stop-color="#ff2014" stop-opacity="0"/>
                        </linearGradient>
                        <linearGradient id="gamer-shine" x1="0" y1="0" x2="1" y2="0">
                            <stop stop-color="#fff" stop-opacity="0"/>
                            <stop offset=".5" stop-color="#ffe6df" stop-opacity=".22"/>
                            <stop offset="1" stop-color="#fff" stop-opacity="0"/>
                        </linearGradient>
                        <linearGradient id="gamer-strip" x1="0" y1="0" x2="0" y2="1">
                            <stop stop-color="#ff2a1a" stop-opacity="0"/>
                            <stop offset=".25" stop-color="#ff5a44"/>
                            <stop offset=".75" stop-color="#ff2a1a"/>
                            <stop offset="1" stop-color="#ff2a1a" stop-opacity="0"/>
                        </linearGradient>
                        {{-- Vidrio lateral del gabinete, para que el destello no se salga del cristal. --}}
                        <clipPath id="gamer-glass">
                            <polygon points="1152,212 1528,38 1552,650 1150,642"/>
                        </clipPath>
                    </defs>
                    {{-- Haces de luz que caen detrás del gabinete. --}}
                    <g class="gamer-rays">
                        <polygon class="gamer-ray" points="1360,-40 1470,-40 1760,763 1080,763" fill="url(#gamer-ray)"/>
                        <polygon class="gamer-ray gamer-ray-2" points="1640,-40 1720,-40 2061,700 1700,763" fill="url(#gamer-ray)"/>
                        <polygon class="gamer-ray gamer-ray-3" points="1180,-40 1250,-40 1320,763 900,763" fill="url(#gamer-ray)"/>
                    </g>
                    <g class="gamer-mist">
                        <ellipse cx="1000" cy="631" rx="300" ry="100" fill="url(#gamer-mist-glow)"/>
                        <ellipse cx="1865" cy="565" rx="270" ry="170" fill="url(#gamer-mist-glow)"/>
                        <ellipse cx="620" cy="715" rx="420" ry="90" fill="url(#gamer-mist-glow)"/>
                    </g>
                    <g class="gamer-mist gamer-mist-back">
                        <ellipse cx="1050" cy="560" rx="250" ry="125" fill="url(#gamer-mist-glow)"/>
                        <ellipse cx="1950" cy="450" rx="190" ry="230" fill="url(#gamer-mist-glow)"/>
                        <ellipse cx="1450" cy="700" rx="520" ry="70" fill="url(#gamer-mist-glow)"/>
                    </g>
                    {{-- Reflejo de luz sobre el piso, bajo el gabinete. --}}
                    <ellipse class="gamer-floor" cx="1440" cy="700" rx="560" ry="46" fill="url(#gamer-floor-glow)"/>
                    <g class="gamer-fans" fill="url(#gamer-fan-glow)">
                        <ellipse cx="1707" cy="212" rx="49" ry="74"/>
                        <ellipse cx="1716" cy="366" rx="50" ry="76"/>
                        <ellipse cx="1721" cy="519" rx="51" ry="77"/>
                        <ellipse cx="1245" cy="329" rx="52" ry="65"/>
                        <ellipse cx="1331" cy="240" rx="65" ry="21"/>
                        <ellipse cx="1410" cy="212" rx="62" ry="21"/>
                        <ellipse cx="1509" cy="182" rx="60" ry="22"/>
                    </g>
                    {{-- Tira de luz frontal del gabinete. --}}
                    <g class="gamer-strip-light" stroke-linecap="round">
                        <path d="M1593 250 1600 640" stroke="url(#gamer-strip)" stroke-width="14" opacity=".25"/>
                        <path d="M1593 250 1600 640" stroke="url(#gamer-strip)" stroke-width="4"/>
                    </g>
                    {{-- Destello que recorre el cristal lateral. --}}
                    <g clip-path="url(#gamer-glass)">
                        <g class="gamer-shine"><rect x="980" y="-120" width="160" height="1000" fill="url(#gamer-shine)" transform="rotate(18 1060 380)"/></g>
                    </g>
                    <g class="gamer-laser" stroke-linecap="round">
                        <path class="gamer-laser-aura" d="M1785 231 2061 83M940 612 1157 495M2061 520 1790 610" stroke="#ff2418" stroke-width="5"/>
                        <path class="gamer-laser-trace" d="M1785 231 2061 83" pathLength="1000" stroke="url(#gamer-laser-glow)" stroke-width="4"/>
                        <path class="gamer-laser-trace gamer-laser-low" d="M940 612 1157 495" pathLength="1000" stroke="url(#gamer-laser-glow)" stroke-width="3"/>
                        <path class="gamer-laser-trace gamer-laser-third" d="M2061 520 1790 610" pathLength="1000" stroke="url(#gamer-laser-glow)" stroke-width="3"/>
                    </g>
                    <g class="gamer-embers" fill="#ffb292">
                        @foreach ([[965, 650], [1090, 590], [1860, 610], [1960, 470], [1020, 540], [1910, 690], [1120, 700], [1825, 420], [2020, 610], [890, 710], [1880, 530], [1060, 660], [760, 700], [820, 640], [1180, 720], [1990, 560], [1840, 700], [930, 580], [1780, 640], [700, 740], [2040, 690], [1000, 720], [1140, 640], [1930, 380]] as $ember)
                            <circle class="gamer-ember" cx="{{ $ember[0] }}" cy="{{ $ember[1] }}" r="{{ $loop->index % 3 === 0 ? 2.4 : ($loop->index % 3 === 1 ? 1.6 : 1.1) }}" style="--ember-delay: -{{ $loop->index * 0.55 }}s; --ember-duration: {{ 4.5 + $loop->index % 5 }}s; --ember-x: {{ ($loop->index % 2 ? 1 : -1) * (12 + $loop->index % 4 * 9) }}px"/>
                        @endforeach
                    </g>
                </svg>
                {{-- Línea de escaneo tipo HUD que recorre la escena de vez en cuando. --}}
                <div class="gamer-scan"></div>
            </div>
        </div>
    </div>
</div>

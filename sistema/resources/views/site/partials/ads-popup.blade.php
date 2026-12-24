{{--
    Ventana al entrar, sin ser invasiva (ads.js): aparece unos segundos después de cargar, se cierra sola, con la X,
    con Esc o tocando fuera, y no se repite según su frecuencia. En celular es una tarjeta abajo, no pantalla completa
    (Google penaliza las ventanas que tapan el contenido). La imagen está en <template>: no se descarga hasta mostrarse.
--}}
@if (count($ads))
    <div class="ad-pop" data-ad-pop hidden>
        <div class="ad-pop-card" role="dialog" aria-modal="false" aria-label="Promoción">
            <button type="button" class="ad-pop-close" data-ad-close aria-label="Cerrar promoción">×</button>
            <div class="ad-pop-body" data-ad-body></div>
            <span class="ad-pop-timer" data-ad-timer aria-hidden="true"></span>
        </div>
    </div>
    @foreach ($ads as $ad)
        <template data-ad-template data-ad-id="{{ $ad['id'] }}" data-delay="{{ $ad['delay'] }}" data-duration="{{ $ad['duration'] }}" data-frequency="{{ $ad['frequency'] }}" data-shape="{{ $ad['shape'] ?? 'auto' }}">
            @if ($ad['link'])<a href="{{ $ad['link'] }}" data-ad-click @if (\App\Models\Banner::isExternal($ad['link'])) rel="sponsored noopener" target="_blank" @endif>@endif
            <span class="ad-media">
                @if ($ad['image'])
                    <picture>
                        @if ($ad['image_mobile'])<source media="(max-width: 640px)" srcset="{{ $ad['image_mobile'] }}" />@endif
                        <img src="{{ $ad['image'] }}" alt="{{ $ad['alt'] }}" width="1200" height="1200" decoding="async" />
                    </picture>
                @endif
                @if (! empty($ad['video']))
                    @include('site.partials.ad-video', ['src' => $ad['video'], 'type' => $ad['video_type'], 'solo' => ! $ad['image'], 'label' => $ad['alt']])
                @endif
            </span>
            @if ($ad['link'])</a>@endif
            @if (! empty($ad['video']))
                @include('site.partials.ad-video-controls', ['pause' => false])
            @endif
        </template>
    @endforeach
@endif

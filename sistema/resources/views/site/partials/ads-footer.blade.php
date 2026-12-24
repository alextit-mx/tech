{{-- Publicidad antes del pie de página: una franja; si hay varias, rotan (ads.js). Carga diferida: no afecta la velocidad. --}}
@if (count($ads))
    <aside class="ad-strip" aria-label="Promociones" data-ad-strip data-autoplay-interval="6000">
        <span class="ad-strip-tag" aria-hidden="true">Promoción</span>
        @foreach ($ads as $ad)
            <figure class="ad-slide {{ $loop->first ? 'is-active' : '' }} {{ $ad['image_mobile'] ? 'has-mobile' : '' }}" data-ad-id="{{ $ad['id'] }}" @unless ($loop->first) aria-hidden="true" @endunless>
                @if ($ad['link'])<a href="{{ $ad['link'] }}" data-ad-click @if (\App\Models\Banner::isExternal($ad['link'])) rel="sponsored noopener" target="_blank" @endif @unless ($loop->first) tabindex="-1" @endunless>@endif
                <span class="ad-media">
                    @if ($ad['image'])
                        <picture>
                            @if ($ad['image_mobile'])<source media="(max-width: 640px)" srcset="{{ $ad['image_mobile'] }}" />@endif
                            <img src="{{ $ad['image'] }}" alt="{{ $ad['alt'] }}" width="2400" height="400" loading="lazy" decoding="async" />
                        </picture>
                    @endif
                    @if (! empty($ad['video']))
                        @include('site.partials.ad-video', ['src' => $ad['video'], 'type' => $ad['video_type'], 'solo' => ! $ad['image'], 'label' => $ad['alt']])
                    @endif
                </span>
                @if ($ad['link'])</a>@endif
                @if (! empty($ad['video']))
                    @include('site.partials.ad-video-controls')
                @endif
            </figure>
        @endforeach
        @if (count($ads) > 1)
            <div class="ad-strip-dots" aria-hidden="true">
                @foreach ($ads as $ad)<i class="{{ $loop->first ? 'is-active' : '' }}"></i>@endforeach
            </div>
        @endif
    </aside>
@endif

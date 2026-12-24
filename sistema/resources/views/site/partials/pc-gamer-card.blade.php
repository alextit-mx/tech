<article class="gamer-card hud-panel hud-soft-card" @if (!empty($budgetId)) id="{{ $budgetId }}" @endif>
    @if ($item['image'])
        <a class="gamer-card-media showcase" href="{{ $item['url'] }}" tabindex="-1" aria-hidden="true">
            <x-product-image src="{{ $item['image'] }}" alt="" width="640" height="400" sizes="(max-width: 640px) calc(100vw - 40px), (max-width: 1050px) 44vw, 30vw" loading="lazy" />
        </a>
    @endif
    <div class="gamer-card-body">
        @unless ($item['image'])<p class="gamer-photo-note">Fotografía pendiente</p>@endunless
        <h3><a href="{{ $item['url'] }}">{{ $item['name'] }}</a></h3>
        <dl class="b-specs">
            @foreach ($item['highlights'] as $highlight)
                <div><dt>{{ $highlight['label'] }}</dt><dd>{{ $highlight['value'] }}</dd></div>
            @endforeach
        </dl>
        <p class="gamer-card-price">{{ $item['price'] !== null ? money($item['price']) : 'Cotizar' }}<small>{{ $item['price'] !== null ? 'MXN · IVA incluido' : 'Solicita el precio del día' }}</small></p>
        <span class="stock" data-level="{{ $item['level'] }}">{{ $item['availability'] }}</span>
        <a class="btn btn-ghost" href="{{ $item['url'] }}">Ver equipo <span class="sr-only">{{ $item['name'] }}</span><span aria-hidden="true">↗</span></a>
    </div>
</article>

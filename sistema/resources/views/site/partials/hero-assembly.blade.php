<div class="post assembly" role="img" aria-label="{{ $summary }}">
    <div aria-hidden="true">
        @foreach ($pieces as [$label, $value, $glyph])
            <div class="row assembly-piece" data-assembly-piece>
                {!! $icon($glyph) !!}
                <span class="label">{{ $label }}</span>
                <span class="assembly-state">
                    <span class="assembly-pending">instalando…</span>
                    <span class="ok">{{ $value }} {!! $icon('check') !!}</span>
                </span>
                <span class="assembly-scan"></span>
            </div>
        @endforeach
        <div class="row assembly-final">
            <span class="label">{{ $final }}</span><span class="bar"><i></i></span><span class="pct">100 %</span>
        </div>
    </div>
</div>

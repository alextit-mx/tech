{{-- Temporada navideña: se muestra del 1 de diciembre al 6 de enero y se quita sola. --}}
@php($xmasNow = now('America/Mexico_City'))
@if ($xmasNow->month === 12 || ($xmasNow->month === 1 && $xmasNow->day <= 6))
<style>
    .xmas-bar { position: relative; z-index: 60; overflow: hidden; background: linear-gradient(90deg, #7f1d1d, #b91c1c 30%, #15803d 70%, #14532d); color: #fff; font: 600 13px/1.3 system-ui, -apple-system, 'Segoe UI', sans-serif; text-align: center; padding: 30px 44px 10px; letter-spacing: .01em; }
    .xmas-bar b { color: #fde68a; }
    .xmas-bar a { color: #fff; text-decoration: underline; text-underline-offset: 2px; margin-left: 6px; }
    .xmas-bar .xmas-close { position: absolute; right: 10px; top: 50%; transform: translateY(-30%); width: 26px; height: 26px; border: 0; border-radius: 99px; background: rgba(255,255,255,.15); color: #fff; cursor: pointer; font-size: 16px; line-height: 26px; }
    .xmas-bar .xmas-close:hover { background: rgba(255,255,255,.28); }
    .xmas-star { display: inline-block; width: 14px; height: 14px; vertical-align: -2px; margin: 0 6px; fill: #fde68a; animation: xmas-twinkle 1.8s ease-in-out infinite; }
    .xmas-lights { position: absolute; left: 0; right: 0; top: 0; height: 26px; display: flex; justify-content: space-around; pointer-events: none; }
    .xmas-lights::before { content: ''; position: absolute; left: 0; right: 0; top: 4px; border-top: 2px solid #1f2937; border-radius: 50%; }
    .xmas-lights i { position: relative; top: 7px; width: 12px; height: 18px; border-radius: 50% 50% 45% 45%; background: radial-gradient(circle at 35% 30%, #fff8 0 18%, transparent 40%), var(--c); box-shadow: 0 3px 14px 3px var(--c); animation: xmas-blink 1.4s ease-in-out infinite; animation-delay: var(--d); }
    .xmas-lights i::before { content: ''; position: absolute; top: -5px; left: 3px; width: 6px; height: 6px; border-radius: 2px; background: #374151; }
    @media (max-width: 640px) { .xmas-lights i:nth-child(even) { display: none; } }
    #xmas-snow { position: fixed; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 9999; }
    /* Gorro de Santa para el asistente (la tarjeta de video). Solo en la cara frontal y oculto de espaldas. */
    .assistant-avatar-face.is-front::after { content: ''; position: absolute; left: 31%; top: -22%; width: 62%; height: 51%; pointer-events: none; backface-visibility: hidden; -webkit-backface-visibility: hidden; transform: rotate(-8deg); transform-origin: 50% 90%; filter: drop-shadow(0 3px 4px rgb(0 0 0 / 45%)); animation: xmas-hat 3s ease-in-out infinite alternate;
        background: url("{{ asset('img/avatar/santa-hat.webp') }}") center / contain no-repeat; }
    @keyframes xmas-hat { to { transform: rotate(-4deg); } }
    @keyframes xmas-blink { 50% { opacity: .35; box-shadow: none; } }
    @keyframes xmas-twinkle { 50% { transform: scale(.75) rotate(20deg); opacity: .7; } }
    @media (prefers-reduced-motion: reduce) { .xmas-lights i, .xmas-star, .assistant-avatar-face::after { animation: none; } #xmas-snow { display: none; } }
</style>

<div class="xmas-bar" id="xmas-bar" role="note">
    <div class="xmas-lights" aria-hidden="true">
        @foreach (range(1, 24) as $i)
            <i style="--c: {{ ['#ef4444', '#facc15', '#22c55e', '#3b82f6', '#f97316'][$i % 5] }}; --d: {{ ($i % 7) * 0.2 }}s"></i>
        @endforeach
    </div>
    <svg class="xmas-star" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l2.9 6.9 7.1.6-5.4 4.7 1.6 7L12 17.8 5.8 21.2l1.6-7L2 9.5l7.1-.6z"/></svg>
    <b>¡Felices fiestas!</b> Regala tecnología esta Navidad en Tech Computer
    <a href="{{ url('/tienda') }}">Ver ofertas</a>
    <svg class="xmas-star" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l2.9 6.9 7.1.6-5.4 4.7 1.6 7L12 17.8 5.8 21.2l1.6-7L2 9.5l7.1-.6z"/></svg>
    <button type="button" class="xmas-close" aria-label="Cerrar aviso" onclick="this.parentElement.remove();try{sessionStorage.setItem('xmasBar','0')}catch(e){}">×</button>
</div>
<canvas id="xmas-snow" aria-hidden="true"></canvas>

<script>
(() => {
    try { if (sessionStorage.getItem('xmasBar') === '0') document.getElementById('xmas-bar')?.remove(); } catch (e) {}
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const c = document.getElementById('xmas-snow'), x = c.getContext('2d');
    let w, h, flakes = [];
    const resize = () => {
        w = c.width = innerWidth; h = c.height = innerHeight;
        const n = Math.min(90, Math.round(w / 16));
        flakes = Array.from({ length: n }, () => ({ x: Math.random() * w, y: Math.random() * h, r: 1 + Math.random() * 2.6, s: .4 + Math.random() * 1.1, d: Math.random() * Math.PI * 2 }));
    };
    resize(); addEventListener('resize', resize);
    const draw = () => {
        x.clearRect(0, 0, w, h);
        x.fillStyle = 'rgba(255,255,255,.85)';
        x.shadowColor = 'rgba(148,163,184,.6)'; x.shadowBlur = 3;
        for (const f of flakes) {
            f.y += f.s; f.d += .01; f.x += Math.sin(f.d) * .4;
            if (f.y > h + 5) { f.y = -5; f.x = Math.random() * w; }
            x.beginPath(); x.arc(f.x, f.y, f.r, 0, Math.PI * 2); x.fill();
        }
        if (!document.hidden) requestAnimationFrame(draw); else setTimeout(() => requestAnimationFrame(draw), 500);
    };
    requestAnimationFrame(draw);
})();
</script>
@endif

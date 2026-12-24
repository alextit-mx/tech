{{--
    Controles del video de un anuncio. Los navegadores no dejan reproducir audio sin que la persona lo pida: el video
    arranca en silencio y «Activar sonido» aparece solo si el video tiene audio (ads.js lo detecta).
--}}
<button type="button" class="ad-video-sound" data-ad-video-sound aria-pressed="false" hidden>
    <svg class="is-off" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5z"/><line x1="22" y1="9" x2="16" y2="15"/><line x1="16" y1="9" x2="22" y2="15"/></svg>
    <svg class="is-on" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M19 5a10 10 0 0 1 0 14"/></svg>
    <span data-ad-video-sound-label>Activar sonido</span>
</button>
@if ($pause ?? true)
    <button type="button" class="ad-video-toggle" data-ad-video-toggle aria-label="Pausar video" hidden><span aria-hidden="true">❚❚</span></button>
@endif

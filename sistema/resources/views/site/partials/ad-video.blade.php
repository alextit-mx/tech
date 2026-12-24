{{--
    Video de un anuncio. Con imagen, va encima de ella (la imagen es la portada y lo que ve Google); sin imagen
    («solo»), el video es el anuncio y lleva la descripción como etiqueta. Se carga y reproduce solo a la vista, en
    silencio y en bucle (ads.js); con «menos movimiento» o ahorro de datos solo se muestra su primer cuadro.
    Los botones (sonido y pausa) van en ad-video-controls, FUERA del enlace del anuncio.
--}}
@if ($solo ?? false)
    <video class="ad-video is-solo" data-ad-video data-src="{{ $src }}" data-type="{{ $type }}" muted loop playsinline preload="none" aria-label="{{ $label ?? '' }}"></video>
@else
    <video class="ad-video" data-ad-video data-src="{{ $src }}" data-type="{{ $type }}" muted loop playsinline preload="none" aria-hidden="true"></video>
@endif

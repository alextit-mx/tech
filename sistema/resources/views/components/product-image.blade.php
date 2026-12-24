@props(['src', 'sizes' => '(max-width: 640px) calc((100vw - 42px) / 2), (max-width: 920px) 30vw, 280px'])
@php($srcset = \App\Support\ImageVariants::srcset($src))
<img src="{{ $src }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif {{ $attributes }} />

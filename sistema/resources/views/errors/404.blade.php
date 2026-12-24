@extends('layouts.site')

@section('title', 'Página no encontrada | Tech Computer')
@section('description', 'Encuentra componentes, PC gamer y servicio técnico en Tech Computer.')
@push('head')
<meta name="robots" content="noindex,follow" />
@endpush

@section('before')
<div class="backdrop" aria-hidden="true"></div>
@endsection

@section('content')
<main class="page error-page">
    <div class="page-head">
        <p class="eyebrow">Error 404 · Tech Computer</p>
        <h1>Página no encontrada</h1>
        <p class="intro">Esta dirección ya no está disponible o cambió. Busca tu producto o sigue explorando.</p>
    </div>
    <form class="big-search" action="/buscar" role="search">
        <label class="sr-only" for="error-search">Buscar productos en la tienda</label>
        <input id="error-search" type="search" name="q" placeholder="¿Qué necesitas para tu PC?" />
        <button class="btn btn-primary" type="submit">Buscar</button>
    </form>
    <nav class="error-links" aria-label="Continuar en Tech Computer">
        <a class="btn btn-ghost" href="/tienda">Tienda</a>
        <a class="btn btn-ghost" href="/tienda/pcs-armadas">PC gamer · equipos armados</a>
        <a class="btn btn-ghost" href="/arma-tu-pc">Arma tu PC</a>
        <a class="btn btn-ghost" href="/servicio-tecnico">Servicio técnico</a>
    </nav>
</main>
@endsection

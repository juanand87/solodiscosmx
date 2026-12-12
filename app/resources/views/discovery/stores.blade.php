@extends('layout')
@section('content')
<link rel="stylesheet" href="{{ asset('store-directory.css') }}?v=1">
<script src="{{ asset('store-directory.js') }}?v=1" defer></script>
<div class="store-directory">
<nav class="discovery-breadcrumb" aria-label="Ruta de navegación"><a href="{{ route('catalog') }}">Inicio</a><span aria-hidden="true">›</span><span>Tiendas de discos</span></nav>
<div class="heading"><div><span class="eyebrow">DISTINTAS TIENDAS, UN CATÁLOGO</span><h1>Tiendas de discos en México</h1><p>Encuentra tu tienda, explora sus CDs y vinilos y compara precios.</p></div></div>
<form class="directory-tools" action="{{ route('public-stores.index') }}" method="get" role="search" aria-label="Buscar tiendas">
<label class="directory-search"><span class="sr-only">Buscar tienda</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input name="q" maxlength="150" value="{{ request('q') }}" placeholder="Buscar tienda…"></label>
<label class="directory-sort">Ordenar por<select name="sort" data-auto-submit><option value="name" @selected(request('sort','name')==='name')>Nombre A–Z</option><option value="products" @selected(request('sort')==='products')>Más productos</option></select></label>
<button class="button">Buscar</button>@if(request()->filled('q')||request()->filled('sort'))<a class="directory-reset" href="{{ route('public-stores.index') }}">Restablecer</a>@endif
</form>
<p class="directory-result-count">{{ $publicStores->count() }} {{ $publicStores->count()===1?'tienda':'tiendas' }}</p>
<div class="directory-grid">
@forelse($publicStores as $publicStore)
@php($storeUrl=url(app(\App\Services\CatalogDiscovery::class)->storePath($publicStore)))
<article class="directory-card">
<a class="directory-identity" href="{{ $storeUrl }}" aria-label="Ver catálogo de {{ $publicStore->name }}"><span class="directory-logo">@if($publicStore->logo_url)<img src="{{ $publicStore->logo_url }}" alt="" loading="lazy" referrerpolicy="no-referrer"><span hidden aria-hidden="true">{{ mb_substr($publicStore->name,0,1) }}</span>@else<span aria-hidden="true">{{ mb_substr($publicStore->name,0,1) }}</span>@endif</span><h2>{{ $publicStore->name }}<span>Ver catálogo <span aria-hidden="true">→</span></span></h2></a>
<div class="directory-counts" aria-label="Discos disponibles en {{ $publicStore->name }}">
@foreach(['cd'=>'CDs','vinyl'=>'Vinilos'] as $format=>$label)
<a href="{{ $storeUrl }}?format={{ $format }}" aria-label="Ver {{ number_format($publicStore->{$format.'_count'},0,',','.') }} {{ $label }} en {{ $publicStore->name }}">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="2"/>@if($format==='vinyl')<circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="8"/>@else<path d="M5 10a8 8 0 0 1 5-5m4 14a8 8 0 0 0 5-5"/>@endif</svg><strong>{{ number_format($publicStore->{$format.'_count'},0,',','.') }}</strong><span>{{ $label }}</span></a>
@endforeach
</div>
@unless($publicStore->has_publications)<p class="directory-empty-store">Sin discos disponibles por ahora</p>@endunless
</article>
@empty<p class="directory-no-results">No encontramos tiendas con ese nombre. <a href="{{ route('public-stores.index') }}">Ver todas las tiendas</a></p>@endforelse
</div>
</div>
@endsection

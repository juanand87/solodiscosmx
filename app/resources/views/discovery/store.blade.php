@extends('layout')
@section('content')
<link rel="stylesheet" href="{{ asset('store-catalog.css') }}?v=2">
<div class="store-catalog">
<section class="shop-hero" aria-labelledby="shop-title">
<div class="shop-identity">
<div class="shop-logo">@if($publicStore->logo_url)<img src="{{ $publicStore->logo_url }}" alt="Logo de {{ $publicStore->name }}" referrerpolicy="no-referrer">@else<span aria-hidden="true">{{ mb_substr($publicStore->name,0,1) }}</span>@endif</div>
<div class="shop-intro"><nav class="shop-breadcrumb" aria-label="Ruta de navegación"><a href="{{ route('public-stores.index') }}">Tiendas</a><span aria-hidden="true">›</span><span>{{ $publicStore->name }}</span></nav>
<div class="shop-title-row"><h1 id="shop-title">{{ $publicStore->name }}</h1>@include('discovery.store-socials')</div><h2>Catálogo de CDs y vinilos</h2>
<p>Consulta las publicaciones disponibles de {{ $publicStore->name }}.<br>En cada producto puedes comparar el disco con las alternativas de otras tiendas.</p></div>
</div>
<div class="shop-summary" aria-label="Catálogo disponible de la tienda">
@foreach([['total','Productos disponibles'],['cd','CDs'],['vinyl','Vinilos']] as [$key,$label])
@php($statQuery=array_merge(request()->only('q','condition','sort'),$key==='total'?[]:['format'=>$key]))
<a @class(['shop-stat','shop-stat-total'=>$key==='total']) href="{{ url($hubPath).($statQuery?'?'.http_build_query($statQuery):'') }}" aria-label="{{ $key==='total'?'Ver todos los discos':'Filtrar por '.$label }}" @if(($key==='total'&&!request()->filled('format'))||request('format')===$key) aria-current="true" @endif>
@if($key==='total')<svg viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><ellipse cx="20" cy="10" rx="15" ry="6"/><path d="M5 10v7c0 3.3 6.7 6 15 6s15-2.7 15-6v-7M5 17v7c0 3.3 6.7 6 15 6s15-2.7 15-6v-7M5 24v6c0 3.3 6.7 6 15 6s15-2.7 15-6v-6"/></svg>
@else<svg viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="20" cy="20" r="16"/><circle cx="20" cy="20" r="3"/><path d="M9 17a12 12 0 0 1 8-8m6 22a12 12 0 0 0 8-8"/></svg>@endif
<div><strong>{{ number_format($storeSummary[$key],0,'.',',') }}</strong><span>{{ $label }}</span></div>
</a>@endforeach
</div>
</section>
<form class="shop-filters" method="get" action="{{ url($hubPath) }}" role="search" aria-label="Buscar en el catálogo de {{ $publicStore->name }}">
@if(request()->filled('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif
<label class="shop-search"><span class="sr-only">Buscar disco, artista o álbum</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><input name="q" data-artist-autocomplete="{{ route('search.artists') }}" data-artist-store="{{ $publicStore->id }}" value="{{ request('q') }}" maxlength="150" placeholder="Buscar en {{ $publicStore->name }}…"></label>
<label>Formato<select name="format"><option value="">CD y vinilo</option><option value="cd" @selected(request('format')==='cd')>CD</option><option value="vinyl" @selected(request('format')==='vinyl')>Vinilo</option></select></label>
<label>Condición<select name="condition"><option value="">Todas</option><option value="new" @selected(request('condition')==='new')>Nuevo</option><option value="used" @selected(request('condition')==='used')>Usado</option><option value="unknown" @selected(request('condition')==='unknown')>Sin especificar</option></select></label>
<button class="button shop-filter-button"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/><circle cx="8" cy="6" r="2" fill="currentColor"/><circle cx="16" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/></svg>Filtrar</button><a class="shop-reset" href="{{ url($hubPath) }}">Restablecer</a>
</form>
<div class="shop-results-heading"><h2><strong>{{ number_format($publications->total(),0,'.',',') }}</strong> {{ $publications->total()===1?'disco disponible':'discos disponibles' }} en {{ $publicStore->name }}</h2>
<form method="get" action="{{ url($hubPath) }}" class="shop-sort">
@foreach(request()->only('q','format','condition') as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
<label for="shop-sort">Ordenar por:</label><select id="shop-sort" name="sort" data-auto-submit>@foreach(['recent'=>'Más recientes','price_asc'=>'Menor precio','price_desc'=>'Mayor precio','artist'=>'Artista A–Z','title'=>'Álbum A–Z'] as $key=>$label)<option value="{{ $key }}" @selected(request('sort','recent')===$key)>{{ $label }}</option>@endforeach</select><noscript><button class="button secondary">Ordenar</button></noscript>
</form></div>
<div class="shop-products" data-catalog-page>
@forelse($publications as $publication)@include('discovery.store-card')
@empty<section class="panel shop-empty">@if($storeSummary['total']===0)<h2>Sin discos disponibles por ahora</h2><p>El catálogo de esta tienda aparecerá aquí cuando haya publicaciones disponibles en SoloDiscos.</p><a class="button secondary" href="{{ route('public-stores.index') }}">Explorar otras tiendas</a>@else<h2>No hay discos disponibles con estos filtros</h2><p>Prueba con otro artista, álbum, formato o condición.</p><a class="button secondary" href="{{ url($hubPath) }}">Ver todo el catálogo</a>@endif</section>@endforelse
</div>
{{ $publications->links('pagination') }}
<p class="shop-buy-note">La compra se realiza directamente en {{ $publicStore->name }}. Precios + envío.</p>
</div>
@endsection

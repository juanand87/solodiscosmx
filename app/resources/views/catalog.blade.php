@extends('layout')
@section('content')
@php($isLanding=!request()->filled('q')&&!request()->filled('format')&&!request()->filled('condition')&&(int)request('page',1)===1)
@if($isLanding) @include('storefront.home-hero') @else
<div class="catalog-intro"><span class="eyebrow">ENCUENTRA TU PRÓXIMA ESCUCHA</span><h1>{{ request('q')?'Resultados para “'.request('q').'”':(request('format')==='vinyl'?'Vinilos en México: compara precios.':(request('format')==='cd'?'CDs en México: compara precios.':'Tu próxima colección empieza aquí.')) }}</h1><p>Distintas tiendas, todos los precios y una decisión que es tuya.</p></div>
@endif
@unless($isLanding)
<form class="home-search mobile-catalog-search" role="search" method="get" action="{{ route('catalog') }}#catalogo">@foreach(request()->only('format','condition','sort','per_page') as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach<label class="sr-only" for="mobile-query">Buscar un artista o álbum</label><input id="mobile-query" type="search" name="q" data-artist-autocomplete="{{ route('search.artists') }}" value="{{ request('q') }}" placeholder="Busca un artista o álbum…"><button type="submit" aria-label="Buscar en el catálogo">→</button></form>
<div data-mobile-advanced-slot></div>
@endunless
@if($isLanding) @include('storefront.featured') @endif
<details class="catalog-advanced" id="busqueda-avanzada" open><summary>Búsqueda avanzada</summary>
<form class="search music-search" id="buscar" method="get" action="{{ route('catalog') }}#catalogo">
<div class="search-input-wrap"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><label class="sr-only" for="music-query">Artista o álbum</label><input id="music-query" name="q" data-artist-autocomplete="{{ route('search.artists') }}" aria-label="Artista o álbum" placeholder="Busca un artista o álbum" value="{{ request('q') }}"></div>
<label class="search-select"><span>Formato</span><select name="format" aria-label="Formato"><option value="">CD y vinilo</option><option value="cd" @selected(request('format')==='cd')>CD</option><option value="vinyl" @selected(request('format')==='vinyl')>Vinilo</option></select></label>
<label class="search-select"><span>Condición</span><select name="condition" aria-label="Condición"><option value="">Todas</option><option value="new" @selected(request('condition')==='new')>Nuevo</option><option value="used" @selected(request('condition')==='used')>Usado</option><option value="unknown" @selected(request('condition')==='unknown')>Sin especificar</option></select></label>
<input type="hidden" name="per_page" value="{{ $perPage }}">@if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif<button class="button lime-button">Buscar discos</button></form>
</details>
@if($isLanding && $partnerStores->isNotEmpty()) @include('storefront.store-strip') @endif
<section class="catalog-section" id="catalogo" data-catalog-page><div class="catalog-heading"><div><span class="eyebrow">LA BÚSQUEDA TERMINA. LA MÚSICA EMPIEZA.</span><h2>{{ request('q')?'Esto encontramos para ti':'Encuentra tu próximo favorito' }}</h2><p>{{ $publications->total() }} {{ $publications->total()===1?'publicación':'publicaciones' }} para explorar y comparar</p></div>@include('storefront.catalog-tools')</div>
<div class="album-grid">@forelse($publications as $publication)
@include('storefront.album-card')
@if($loop->iteration === 10 && $loop->count >= 15)
    @include('storefront.in-feed')
@endif

@empty<section class="panel empty full"><span class="empty-disc disc" aria-hidden="true"></span><h2>{{ request('q')?'No encontramos ese disco':'El catálogo está por comenzar' }}</h2><p>{{ request('q')?'Prueba con otro artista o modifica los filtros.':'Pronto podrás descubrir y comparar CDs y vinilos de distintas tiendas.' }}</p>@if(request()->filled('q')||request()->filled('format')||request()->filled('condition'))<a class="button" href="{{ route('catalog') }}">Explorar todo</a>@endif @auth<a class="button" href="{{ route('admin') }}">Conectar una tienda</a>@endauth</section>@endforelse</div>
{{ $publications->links('pagination') }}</section>
@if($isLanding)
<section class="format-banners" aria-label="Explora por formato"><a class="format-banner vinyl-banner" href="{{ route('catalog',['format'=>'vinyl']) }}"><img src="{{ asset('images/vinyl-editorial.jpg') }}" alt="" loading="lazy"><div><span class="eyebrow">EL RITUAL DE SIEMPRE</span><h2>Hay cosas que<br>suenan mejor en vinilo.</h2><span class="banner-link">Encuentra el tuyo</span></div></a><a class="format-banner compact-banner" href="{{ route('catalog',['format'=>'cd']) }}"><div><span class="eyebrow">UN CLÁSICO QUE SIGUE GIRANDO</span><h2>Una colección.<br>Mil formas de escuchar.</h2><span class="banner-link">Explora los CDs</span></div><div class="mini-silver-disc" aria-hidden="true"></div>@if($bannerCovers->first())<img class="compact-cover" src="{{ $bannerCovers->first()->image }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif</a></section>
<section class="how-it-works" id="como-funciona"><div><span class="eyebrow">ASÍ DE SIMPLE</span><h2>Tu música, a tu manera.</h2></div><article><span class="how-icon">⌕</span><h3>Encuentra ese álbum</h3><p>Busca por artista o título y elige CD o vinilo.</p></article><article><span class="how-icon">≋</span><h3>Compara tus opciones</h3><p>Revisa precios, condición y la descripción de cada tienda.</p></article><article><span class="how-icon">◎</span><h3>Elige dónde comprar</h3><p>Visita la tienda y confirma todos los detalles antes de comprar.</p></article></section>
@endif
@endsection

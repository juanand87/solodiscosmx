@extends('layout')
@section('title',$album->artist.' — '.$album->title.' · '.($format==='cd'?'CD':'Vinilo').' | SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('album-desktop.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('album-availability.css') }}?v=1">
<a class="catalog-back-button" data-catalog-return href="{{ $backUrl }}"><span aria-hidden="true">←</span> Volver al catálogo</a>
<nav class="discovery-breadcrumb" aria-label="Ruta de navegación"><a href="{{ route('catalog') }}">Inicio</a><span aria-hidden="true">›</span><a href="{{ url($artistPath) }}">{{ $album->artist }}</a><span aria-hidden="true">›</span><span>{{ $album->title }} · {{ $format==='cd'?'CD':'Vinilo' }}</span></nav>
<section class="publication-heading panel" data-disc-format="{{ $format }}">
@if($cover)<img class="publication-cover" src="{{ $cover }}" alt="{{ $album->artist }} — {{ $album->title }} · {{ $format==='cd'?'CD':'Vinilo' }}" width="230" height="230" fetchpriority="high" referrerpolicy="no-referrer">@endif
<div><span class="eyebrow">{{ $album->artist }}</span><h1>{{ $album->title }}</h1><div class="format-tabs">@foreach($formats as $otherFormat)<a class="tag {{ $format===$otherFormat?'selected-format':'' }}" href="{{ \App\Services\AlbumUrl::route([$album,$otherFormat]+request()->only('condition','currency','comparison','return_to')) }}">{{ $otherFormat==='cd'?'CD':'Vinilo' }}</a>@endforeach</div>
@if($album->identity_source_url)<small class="identity-credit">Data provided by Discogs. <a href="{{ $album->identity_source_url }}" target="_blank" rel="noopener">Fuente de identificación ↗</a></small>@endif
<p>{{ $album->offers->unique('store_id')->count() }} {{ $album->offers->unique('store_id')->count()===1?'tienda':'tiendas' }} para comparar @if(request('condition')) · {{ ['new'=>'Nuevos','used'=>'Usados','unknown'=>'Condición sin especificar'][request('condition')] }} @endif</p>
@foreach($album->offers->groupBy('currency') as $currency=>$items)<strong class="price">Desde {{ $currency }} {{ number_format($items->min('price'),2,'.',',') }}</strong>@endforeach
<p class="muted">Las ediciones pueden variar. Revisa la descripción de cada tienda.</p></div>
<section class="album-header-rating" aria-label="Calificación del disco">
    <div class="album-rating-score">
        @if($ratings->votes)
        <strong>{{ number_format($ratings->average,1,'.',',') }}<span class="sr-only"> de 5</span></strong>
        @endif
        <span class="album-rating-stars" aria-hidden="true" style="--rating-fill: {{ (float)$ratings->average * 20 }}%">★★★★★</span>
    </div>
    <p class="album-rating-count">{{ $ratings->votes ? '('.number_format($ratings->votes,0,'.',',').' '.($ratings->votes==1?'calificación':'calificaciones').')' : 'Sin calificaciones' }}</p>
    <details class="album-rating-vote">
        <summary><span aria-hidden="true">☆</span> Calificar este disco</summary>
        <form method="post" action="{{ route('albums.rate',$album->id) }}">
            @csrf
            <div class="disc-rating">@for($star=1;$star<=5;$star++)<button type="submit" name="stars" value="{{ $star }}" aria-label="Valorar con {{ $star }} de 5 estrellas" title="{{ $star }} de 5">★</button>@endfor</div>
        </form>
    </details>
    @if(session('rating_saved'))<p role="status">Tu valoración quedó guardada.</p>@endif
</section>
</section>


<section class="panel album-alternatives"><div class="section-heading"><h2><span class="album-desktop-only">Compara precios</span><span class="album-mobile-heading">Compara las alternativas</span></h2><span class="album-store-count">{{ $album->offers->unique('store_id')->count() }} {{ $album->offers->unique('store_id')->count()===1?'tienda encontrada':'tiendas encontradas' }}</span><label class="album-sort-control">Ordenar por: <select data-offer-sort aria-label="Ordenar alternativas"><option value="asc">Menor precio</option><option value="desc">Mayor precio</option></select></label><span class="tag album-mobile-heading">{{ $format==='cd'?'CD':'Vinilo' }}</span></div>
@include('album-price-summary')
@if($album->offers->isEmpty())
@if(request()->filled('condition') || request()->filled('currency') || request()->boolean('comparison'))
<div class="empty"><h2>Sin ofertas disponibles</h2><p>No encontramos ofertas con los filtros seleccionados.</p><a href="{{ \App\Services\AlbumUrl::route([$album,$format]) }}">Ver ficha sin filtros</a></div>
@else
<h3>Sin ofertas disponibles</h3><p class="muted">Actualmente no hay ofertas vigentes para este disco en {{ $format==='cd'?'CD':'vinilo' }}.</p>
@include('album-availability')
@endif
@endif
@php($minimumPrices=$album->offers->groupBy('currency')->map(fn($items)=>$items->min('price')))
@foreach($album->offers as $offer)@php($bestPrice=$offer->price==$minimumPrices[$offer->currency])<article @class(['offer-row','album-offer','offer-best-price'=>$bestPrice]) data-offer-price="{{ $offer->price }}" data-offer-currency="{{ $offer->currency }}">@if($offer->image)<img src="{{ $offer->image }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif
<div class="offer-info"><div class="seller"><span class="seller-label">Vendido por:</span>@if($offer->store->logo_url)<img class="store-logo" src="{{ $offer->store->logo_url }}" alt="Logo de {{ $offer->store->name }}" loading="lazy" referrerpolicy="no-referrer">@endif<strong><a href="{{ url(app(\App\Services\CatalogDiscovery::class)->storePath($offer->store)) }}">{{ $offer->store->name }}</a></strong></div>
<div class="offer-labels">@if($bestPrice)<span class="offer-best-label"><span aria-hidden="true">★</span> Mejor precio</span>@endif
<span class="tag condition-tag">{{ ['new'=>'Nuevo','used'=>'Usado','unknown'=>'Condición sin especificar'][$offer->condition] ?? 'Condición sin especificar' }}</span></div><p class="offer-title">{{ $offer->title }}</p>
<details><summary>Descripción de la tienda</summary><p class="offer-original-title" hidden><strong>Título en la tienda:</strong> {{ $offer->title }}</p><p class="description">{{ $offer->description ?: 'Sin descripción.' }}</p></details></div>
<div class="offer-buy"><strong class="price"><span class="offer-currency">{{ $offer->currency }}</span> {{ number_format($offer->price,2,'.',',') }}</strong><div class="offer-price-details">@include('initial-discount-badge')@include('price-badge')</div><small>+ envío</small><a class="button secondary" href="{{ route('offers.visit',$offer->id) }}" target="_blank" rel="noopener noreferrer">Ver tienda <svg class="offer-external" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 4h6v6m0-6L10 14M10 5H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1v-5"/></svg></a></div></article>@endforeach
@if($album->offers->isNotEmpty())
    @include('storefront.in-feed')
@endif
</section>
@if($album->offers->isNotEmpty())
<details class="album-price-history"><summary><span><strong>Historial de precios</strong><small>Revisa cómo ha variado el precio en cada tienda.</small></span></summary><div class="album-history-links">@foreach($album->offers as $historyOffer)<a href="{{ route('discounts.history',$historyOffer) }}">{{ $historyOffer->store->name }} · {{ $historyOffer->currency }} {{ number_format($historyOffer->price,2,'.',',') }} →</a>@endforeach</div></details>
@endif
@include('purchase-notice')

<nav class="album-discovery-links" aria-label="Explorar más discos"><a href="{{ url($artistPath) }}">Más discos de {{ $album->artist }} →</a></nav>
<a class="catalog-back-button catalog-back-bottom" data-catalog-return href="{{ $backUrl }}"><span aria-hidden="true">←</span> Volver al catálogo</a>
@if($relatedAlbums->isNotEmpty())<section class="related-albums"><h2>Más de {{ $album->artist }} en {{ $format==='cd'?'CD':'vinilo' }}</h2><div class="album-grid">@foreach($relatedAlbums as $publication)@include('storefront.album-card')@endforeach</div><p><a href="{{ url($artistPath) }}">Ver todos sus discos →</a></p></section>@endif
@endsection

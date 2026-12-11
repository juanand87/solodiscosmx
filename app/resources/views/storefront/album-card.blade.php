@php($album=$publication->album)
@php($showSource=!($isLanding??false) && $album->identity_source_url)
@php($matching=$album->offers->where('format',$publication->format))
@php($sellerCount=$matching->unique('store_id')->count())
@php($cheapest=$matching->where('currency','MXN')->sortBy('price')->first())
@php($drop=$cheapest?->getRelation('initialDiscount'))
@if($showSource)<div @class(['album-card-source','featured-card'=>$featured??false]) @if($featured??false) data-logo-item @endif>@endif
<a @class(['album-card','featured-card'=>($featured??false)&&!$showSource]) data-catalog-product @if(($featured??false)&&!$showSource) data-logo-item @endif href="{{ \App\Services\AlbumUrl::route([$album,$publication->format,'return_to'=>request()->getRequestUri()]) }}">
<div class="cover"><span class="cover-format">{{ $publication->format==='cd'?'CD':'VINILO' }}</span>
@if($image=$matching->firstWhere('image','!=',null)?->image)<img data-cover-image src="{{ $image }}" alt="{{ $album->title }}" loading="lazy" referrerpolicy="no-referrer">@else<div class="cover-placeholder"><span class="disc"></span></div>@endif
@if($drop)<span class="cover-discount" title="Bajada desde el primer precio registrado">−{{ number_format($drop['percent'],1,'.',',') }}%</span>@endif<span class="cover-action">Comparar precios</span></div>
<div class="card-info"><span class="card-artist">{{ $album->artist }}</span><h3>{{ $album->title }}@if($featured??false)<span class="featured-format"> ({{ $publication->format==='cd'?'CD':'Vinilo' }})</span>@endif</h3>
@if($drop)<span class="catalog-drop-percent">↓ {{ number_format($drop['percent'],1,'.',',') }}% en {{ $cheapest->store->name }}</span>@endif
<div class="card-price">@foreach($matching->groupBy('currency') as $currency=>$offers)<p><span>Desde</span><strong>{{ $currency==='MXN'?'$':$currency.' ' }}{{ number_format($offers->min('price'),2,'.',',') }}</strong></p>@endforeach @if($drop)<s class="card-old-price" title="Primer precio registrado">${{ number_format($drop['initial'],2,'.',',') }}</s>@endif</div>
<div class="card-bottom"><span>En {{ $sellerCount }} {{ $sellerCount===1?'tienda':'tiendas' }}</span><span class="card-compare-label">Comparar</span></div></div></a>
@if($showSource)<small class="identity-credit"><a href="{{ $album->identity_source_url }}" target="_blank" rel="noopener">Data provided by Discogs ↗</a></small></div>@endif

@php($publicPrices=$album->offers->where('currency','MXN')->sortBy('price')->unique('store_id')->values())
@if($publicPrices->isNotEmpty())
<p class="album-price-summary">{{ $album->artist }} — {{ $album->title }} en {{ $format==='cd'?'CD':'vinilo' }}:
@if($publicPrices->count()>1)compara {{ $publicPrices->count() }} tiendas, desde <strong>${{ number_format($publicPrices->min('price'),2,'.',',') }}</strong>@if($publicPrices->max('price')>$publicPrices->min('price')) hasta ${{ number_format($publicPrices->max('price'),2,'.',',') }}@endif.
@else disponible en {{ $publicPrices->first()->store->name }} por <strong>${{ number_format($publicPrices->first()->price,2,'.',',') }}</strong>.
@endif Precios + envío; las condiciones y ediciones pueden variar.</p>
@endif

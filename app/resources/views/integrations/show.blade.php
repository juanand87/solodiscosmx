@extends('layout')
@section('title','Identificación de publicación · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('integrations.css') }}?v=8">
<script src="{{ asset('discogs-review.js') }}?v=10" defer></script>
@if(request()->routeIs('admin.discogs.*'))@include('discogs.tabs')@endif
<a class="back" href="{{ request()->routeIs('admin.discogs.*')?route('admin.discogs.index'):route('admin.integrations') }}">← Volver a {{ request()->routeIs('admin.discogs.*')?'revisión Discogs':'integraciones' }}</a>
@if(!empty($nextOfferId))<a class="button secondary" href="{{ route('admin.discogs.offer',['offer'=>$nextOfferId,'queue'=>request()->input('queue')==='manual'?'manual':'pending']) }}">Siguiente pendiente →</a>@endif<h1>Identificación de publicación</h1>
<div class="integration-columns"><section class="panel"><h2>Datos de la tienda</h2>
@if(filter_var($offer->image,FILTER_VALIDATE_URL)&&in_array(strtolower(parse_url($offer->image,PHP_URL_SCHEME)??''),['http','https']))<button type="button" class="discogs-store-cover" data-discogs-store-cover data-cover-url="{{ $offer->image }}" data-cover-title="{{ $offer->title }}" aria-label="Ampliar portada de la tienda"><img src="{{ $offer->image }}" alt="Portada de {{ $offer->title }}" loading="lazy" referrerpolicy="no-referrer"><span>Ampliar portada de la tienda</span></button>@else<p class="muted">La tienda no informa una portada.</p>@endif
<h3>{{ $offer->title }}</h3><p>{{ $offer->store->name }} · {{ ['cd'=>'CD','vinyl'=>'Vinilo','unknown'=>'Pendiente'][$offer->format]??$offer->format }}</p><p>Artista actual: <strong>{{ $offer->album?->artist??'Pendiente' }}</strong><br>Álbum actual: <strong>{{ $offer->album?->title??'Pendiente' }}</strong></p>
@php($storeBarcodes=array_values(app(\App\Services\DiscogsMatcher::class)->identifiers($offer)['barcodes']))
<p>Código de barras de la tienda: <strong data-discogs-store-barcode>{{ implode(' · ',$storeBarcodes)?:'No informado' }}</strong></p>
<p>Precio y stock siguen procediendo de la tienda. El formato recibido de Discogs no sustituye al de origen.</p><a href="{{ route('offers.edit',$offer) }}">Revisar publicación de origen →</a>
@if($match)<h3>Identidad anterior a la asociación</h3><pre class="description">{{ json_encode(json_decode($match->original_identity??'{}'),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>@endif</section>
<section class="panel" id="discogs-result" data-discogs-review data-confirm-url="{{ route('admin.integrations.review.confirm',$offer) }}"><h2>Resultado automático</h2>
<form method="post" action="{{ route('admin.integrations.review.search',$offer) }}" data-discogs-search-form>@csrf<button class="button" @disabled(!$integration->enabled)>Analizar este disco ahora</button></form>
<form method="post" action="{{ route('admin.integrations.review.search',$offer) }}" data-discogs-manual-search class="integration-test">
    @csrf
    <label for="discogs-manual-query">Buscar en Discogs</label>
    <div class="integration-controls">
        <input id="discogs-manual-query" type="search" name="query" required minlength="2" maxlength="200" placeholder="Artista, título o código de barras">
        <button type="submit" class="button secondary" @disabled(!$integration->enabled)>Buscar</button>
    </div>
</form>
<p class="muted">Busca referencias en el formato de la tienda para identificar al artista y obtener género y estilo del mismo álbum. No se comparan portadas ni se asigna una edición; el título actual del álbum se conserva.</p>
@if(!$integration->enabled)<p class="muted">Primero configura y activa Discogs en Integraciones.</p>@endif
<p role="status" aria-live="polite" data-discogs-review-message></p><div data-discogs-review-results></div>
@if(in_array($offer->format,['cd','vinyl'],true)&&!$offer->excluded_reason)
<form method="post" action="{{ route('admin.integrations.review.classify',$offer) }}" class="integration-controls">
    @csrf
    <button class="button secondary" name="category" value="Varios">Clasificar como Varios</button>
    <button class="button secondary" name="category" value="OST">Clasificar como OST</button>
</form>
@endif
<div data-discogs-saved-result><span class="tag">{{ ['confirmed'=>'Identificado','ambiguous'=>'Coincidencias por confirmar','not_found'=>'Sin coincidencias','error'=>'Error de consulta','changed'=>'Origen modificado','reverted'=>'Revertido','skipped'=>'Omitido'][$match?->status]??'Pendiente' }}</span><p>{{ $match?->reason??'Todavía no se ha procesado.' }}</p>
@php($evidence=$match?json_decode($match->evidence??'[]',true):[])
@if($match?->status==='confirmed')<h3>Género y estilo</h3><p>Género: <strong>{{ implode(', ',$offer->discogs_genres??[])?:'Sin información confirmada' }}</strong><br>Estilo: <strong>{{ implode(', ',$offer->discogs_styles??[])?:'Sin información confirmada' }}</strong></p><p class="muted">{{ $evidence['taxonomy']['reason']??'Este registro todavía no tiene el nuevo análisis de género y estilo. Puedes completarlo desde Analizar por artista.' }}</p>@foreach($evidence['taxonomy']['release_ids']??[] as $reference)<a href="https://www.discogs.com/release/{{ (int)$reference }}" target="_blank" rel="noopener">Referencia de clasificación {{ (int)$reference }} ↗</a> @endforeach @endif
@if($evidence['artist_only']??false)<p>Artista confirmado: <strong>{{ $evidence['artist_name']??$offer->album?->artist }}</strong></p>@if(!empty($evidence['artist_discogs_id']))<p>Data provided by Discogs. <a href="https://www.discogs.com/artist/{{ (int)$evidence['artist_discogs_id'] }}" target="_blank" rel="noopener">Ver artista en Discogs ↗</a></p>@endif @endif
@if(!empty($evidence['search_total']))<p><strong>{{ number_format($evidence['search_total'],0,'.',',') }} resultados en Discogs.</strong> Mostrando {{ count($candidates) }} candidatos.</p>@endif
@if($match?->status==='ambiguous'&&!$candidates)<p>El análisis anterior no guardó la lista de candidatos. Puedes recuperarla sin volver a procesar el catálogo.</p><form method="post" action="{{ route('admin.integrations.candidates',$offer) }}">@csrf<button class="button" @disabled(!$integration->enabled)>Mostrar candidatos encontrados</button></form>@endif
@if($evidence)<details><summary>Ver evidencias del análisis</summary><pre class="description">{{ json_encode($evidence,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif
@if($work)<p>Álbum central: <strong>{{ $work->title }}</strong></p><p>Géneros: {{ implode(', ',json_decode($work->genres??'[]',true))?:'Sin información' }}<br>Estilos: {{ implode(', ',json_decode($work->styles??'[]',true))?:'Sin información' }}</p>
@if($work->discogs_master_id)<p>Data provided by Discogs. <a href="https://www.discogs.com/master/{{ $work->discogs_master_id }}" target="_blank" rel="noopener">Ver obra en Discogs ↗</a></p>@endif
@endif
@if($edition)<h3>Edición identificada</h3><p>Formato de referencia: {{ $edition->format }} · Cantidad de discos: {{ $edition->disc_count??'Sin información' }}<br>Año de edición: {{ $edition->year??'Sin información' }} · País: {{ $edition->country?:'Sin información' }}</p><p class="muted">La cantidad de discos indica los soportes incluidos en un producto (por ejemplo, 2 LP); no es el stock de la tienda.</p><details><summary>Sello, referencias, códigos y características</summary><pre class="description">{{ json_encode(['sellos'=>json_decode($edition->labels),'identificadores'=>json_decode($edition->identifiers),'características'=>json_decode($edition->characteristics)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details><p>Data provided by Discogs. <a href="{{ $edition->source_url }}" target="_blank" rel="noopener">Ver edición en Discogs ↗</a></p>@elseif($work)<p>Edición exacta sin confirmar. Los datos de una edición candidata no se presentan como características confirmadas de esta publicación.</p>@endif
@if($match?->status==='confirmed')<form method="post" action="{{ route('admin.integrations.revert',$offer) }}">@csrf<button class="button secondary">Revertir asociación</button></form>@endif
</div></section></div>
<dialog class="discogs-cover-dialog" data-discogs-cover-dialog aria-label="Portada del candidato"><button type="button" class="button secondary" data-discogs-cover-close>Cerrar ×</button><img alt="" data-discogs-cover-image><p>Data provided by Discogs.</p></dialog>
@if($candidates)<section class="panel" data-discogs-previous-candidates><h2>Candidatos encontrados en Discogs</h2><p>Estas publicaciones de Discogs se utilizan como referencia para identificar al artista, sin asignar la edición del producto.</p><ul class="discogs-candidates">@foreach($candidates as $candidate)<li><h3><a href="https://www.discogs.com/release/{{ (int)$candidate['id'] }}" target="_blank" rel="noopener">{{ $candidate['title'] }} ↗</a></h3>
@if($candidate['search_only']??false)<p>Formato: {{ implode(', ',(array)($candidate['format']??[]))?:'Sin información' }}</p><p>Género: {{ implode(', ',(array)($candidate['genres']??[]))?:'Sin información' }}</p><p>Estilo: {{ implode(', ',(array)($candidate['styles']??[]))?:'Sin información' }}</p><p>Código de barras: {{ implode(' · ',(array)($candidate['barcodes']??[]))?:'No informado' }}</p><p>{{ implode(' · ',array_filter([$candidate['year']??null,$candidate['country']??null])) }}</p><span class="tag">Resultado de búsqueda · sin contrastar</span>
@else<span class="tag">Candidato contrastado</span><details><summary>Ver evidencias de coincidencia</summary><pre class="description">{{ json_encode($candidate['evidence']??[],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif
</li>@endforeach</ul><small>Data provided by Discogs. Los enlaces de cada candidato llevan a su fuente.</small></section>@endif
@endsection

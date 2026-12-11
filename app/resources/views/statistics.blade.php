@extends('layout')
@section('title','Estadísticas · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('statistics.css') }}">
@if($section==='catalogo')
<link rel="stylesheet" href="{{ asset('engagement.css') }}?v=2">
@include('engagement-modal')
@endif
<div class="heading"><div><h1>{{ ['resumen'=>'Resumen general','audiencia'=>'Audiencia','catalogo'=>'Catálogo','tiendas'=>'Rendimiento de tiendas','mercado'=>'Inteligencia de mercado','informes'=>'Informes'][$section] }}</h1><p>@if($section==='resumen')Estadísticas de SoloDiscos · @endif{{ !empty($filters['store_id']) ? $stores->firstWhere('id',(int)$filters['store_id'])?->name : 'Todas las tiendas' }} · del {{ $filters['from'] }} al {{ $filters['to'] }}</p></div>@if($section==='catalogo')<a class="button secondary" href="{{ route('statistics.export',$filters) }}">Exportar movimientos a CSV</a>@endif</div>
<form class="panel statistics-filters" method="get" action="{{ route('statistics.index') }}">
<input type="hidden" name="section" value="{{ $section }}">
<label>Tienda seleccionada<select name="store_id"><option value="">Todas las tiendas</option>@foreach($stores as $store)<option value="{{ $store->id }}" @selected(($filters['store_id']??'')==$store->id)>{{ $store->name }}{{ !$store->active?' (pausada)':'' }}</option>@endforeach</select></label>
<label>Desde<input type="date" name="from" required value="{{ $filters['from'] }}"></label><label>Hasta<input type="date" name="to" required value="{{ $filters['to'] }}"></label>
<label>Formato<select name="format"><option value="">CD y vinilo</option><option value="cd" @selected(($filters['format']??'')==='cd')>CD</option><option value="vinyl" @selected(($filters['format']??'')==='vinyl')>Vinilo</option></select></label>
@if($section!=='resumen')
<label>Movimiento<select name="type"><option value="">Todos</option>@foreach($types as $key=>$label)<option value="{{ $key }}" @selected(($filters['type']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
<label class="check"><input type="checkbox" name="include_initial" value="1" @checked($filters['include_initial']??false)> Incluir carga inicial</label>
@endif
<div><button class="button">Aplicar filtros</button> <a href="{{ route('statistics.index',['section'=>$section]) }}">Restablecer</a></div></form>
@if($section==='resumen')
<div class="sd-kpis">
@foreach([
    ['users','Visitas confirmadas',$traffic['confirmed']],
    ['eye','Consultas de discos',$metrics['views']],
    ['click','Clics a tienda',$metrics['clicks']],
    ['ratio','Ratio clics / consultas',$metrics['views'] ? number_format(100*$metrics['clicks']/$metrics['views'],1,'.',',').'%' : '—'],
    ['add','Recién agregados',$counts['added']??0],
    ['bag','Posibles copias vendidas',$counts['possible_sale']??0],
] as [$icon,$label,$value])
<div>@include('admin-icon')<strong>{{ is_numeric($value)?number_format($value,0,'.',','):$value }}</strong><span>{{ $label }}</span></div>
@endforeach
</div>
<section class="panel"><h2>Discos con más clics</h2><ol>@forelse(collect($metrics['topClicks'])->take(5) as $disc)<li>{{ $disc->title }} · {{ $disc->total }} clics</li>@empty<li>Sin clics registrados en el período.</li>@endforelse</ol></section>
@endif
@if($section==='catalogo')
<p class="muted">Medimos los cambios desde que cada producto se registra en SoloDiscos. «Agotados» cuenta solo el paso confirmado de con stock a sin stock; «Reposiciones», el paso de sin stock a con stock. Encontrar por primera vez un disco agotado no es un movimiento. «Recién agregados» son novedades disponibles detectadas en SoloDiscos, no necesariamente discos de condición nueva. Las fechas corresponden a la detección. Un agotamiento no confirma una venta.</p>
@endif
@if($section==='audiencia')
@include('web-traffic')
@endif
@if($section==='informes')
<section class="panel"><h2>Movimientos del catálogo</h2><p>Descarga los registros del período con los filtros seleccionados.</p><a class="button" href="{{ route('statistics.export',$filters) }}">Descargar CSV</a></section>
@endif
@if($section==='mercado')
<section class="panel"><h2>Ventas estimadas</h2><a href="{{ route('statistics.index',array_merge($filters,['section'=>'catalogo','type'=>'possible_sale'])) }}">{{ number_format($counts['possible_sale']??0,0,'.',',') }} posibles copias vendidas</a></section>
@include('admin-market')
@endif
@if($section==='tiendas')
@include('engagement-dashboard')
<p><a class="button" href="{{ route('statistics.clicks',array_intersect_key($filters,array_flip(['from','to','store_id','format']))) }}">Ver detalle de clics hacia las tiendas</a></p>
@endif
@if($section==='catalogo')
<div class="statistics-cards">@foreach($types as $key=>$label)<a class="panel" href="{{ route('statistics.index',array_merge($filters,['type'=>$key])) }}"><span>{{ $key==='possible_sale'?'Vendidos':$label }}</span><strong>{{ number_format($counts[$key]??0,0,'.',',') }}</strong>@if($key==='possible_sale')<small>Posibles copias vendidas</small>@endif</a>@endforeach</div>
<p class="muted">«Vendidos» suma posibles copias por la diferencia entre cantidades de stock. Al agotarse o desaparecer después de una extracción completa, la cantidad pasa a cero y se cuenta el stock anterior; si la tienda no informa cantidades, se estima una unidad. Las estimaciones no son ventas confirmadas; pueden incluir ajustes de inventario o retiradas. El registro indica su origen. Los demás cuadros cuentan movimientos, no copias. El filtro de movimiento afecta al listado y al CSV.</p>
@endif
@if($section==='tiendas')
<section class="panel"><h2>Resumen por tienda</h2><div class="table-wrap"><table><thead><tr><th>Tienda</th>@foreach($types as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($byStore as $row)<tr><td><a href="{{ route('statistics.index',array_merge($filters,['store_id'=>$row['id'],'section'=>'tiendas'])) }}">{{ $row['name'] }}</a></td>@foreach($types as $key=>$label)<td>{{ number_format($row['counts'][$key]??0,0,'.',',') }}</td>@endforeach</tr>@empty<tr><td colspan="6">No hay movimientos para estos filtros.</td></tr>@endforelse
</tbody></table></div></section>
@endif
@if($section==='catalogo')
<section class="panel" id="movimientos"><div class="section-heading"><h2>{{ $types[$filters['type']??'']??'Todos los movimientos' }}</h2><p>{{ number_format($events->total(),0,'.',',') }} registros</p></div>
<p class="muted">«Recién agregado» es la primera detección de una oferta en SoloDiscos, aunque el álbum ya exista en otra tienda. La carga inicial se oculta por defecto. El formato y los datos del disco corresponden a su clasificación actual.</p>
<div class="table-wrap"><table><thead><tr><th>Detección</th><th>Movimiento</th><th>Disco / tienda</th><th scope="col">
<form method="get" action="{{ route('statistics.index') }}#movimientos">
<input type="hidden" name="section" value="catalogo">
@foreach($filters as $key=>$value)
@if($key !== 'format' && $value !== null)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
@endforeach
<label>Formato
<select name="format" onchange="this.form.requestSubmit()">
<option value="">Todos</option>
<option value="cd" @selected(($filters['format']??'')==='cd')>CD</option>
<option value="vinyl" @selected(($filters['format']??'')==='vinyl')>Vinilo</option>
</select></label>
<noscript><button type="submit">Filtrar</button></noscript>
</form></th><th>Precio anterior → registrado</th><th>Referencia anterior</th></tr></thead><tbody>
@forelse($events as $event)<tr><td>{{ Carbon\Carbon::parse($event->occurred_at)->format('d/m/Y H:i') }}</td><td><span class="tag">{{ $types[$event->type] }}</span>@if($event->type==='possible_sale')<small><strong>{{ $event->units }}</strong> posibles copias · stock {{ $event->stock_before }} → {{ $event->stock_after }}</small><small>{{ ['reported_quantity'=>'Baja de cantidad informada','reported_to_zero'=>'Última cantidad informada a agotado confirmado','estimated_availability'=>'Disponibilidad estimada: una copia','catalog_disappearance'=>'Desaparición del catálogo: última cantidad registrada'][$event->stock_evidence]??'' }}</small>@endif @if($event->initial_load)<br><small>Carga inicial</small>@endif</td>
<td>@include('engagement-cover',['item'=>$event])<a href="{{ route('offers.edit',$event->offer_id) }}"><strong>{{ $event->artist }}</strong><br>{{ $event->album_title??$event->title }}</a><br><small>{{ $event->store_name }}</small><details><summary>Título y enlace de la tienda</summary><p>{{ $event->title }}</p><a href="{{ $event->url }}" target="_blank" rel="noopener noreferrer">Ver en tienda</a></details></td>
<td>{{ $event->format==='cd'?'CD':'Vinilo' }}</td><td>@if($event->previous_price!==null){{ number_format($event->previous_price,2,'.',',') }} → @endif{{ $event->price!==null?number_format($event->price,2,'.',','):'Sin precio' }}<br><small>{{ $event->currency??'Moneda histórica no registrada' }}</small></td>
<td>@if($event->previous_checked_at){{ Carbon\Carbon::parse($event->previous_checked_at)->format('d/m/Y H:i') }}@else—@endif @if($event->historical)<br><small>Historial recuperado</small>@endif</td></tr>
@empty<tr><td colspan="6">No hay movimientos para estos filtros. Puedes ampliar las fechas o incluir la carga inicial.</td></tr>@endforelse
</tbody></table></div>{{ $events->links('pagination') }}</section>
@endif
@endsection

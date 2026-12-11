@extends('layout')
@section('title','De Regreso · Administración SoloDiscos')
@section('content')
<h1>De Regreso</h1><p>Discos que vuelven a estar disponibles. Revisa las tiendas y envía los recordatorios cuando tú decidas.</p>
<nav class="panel" aria-label="Listados de regreso"><a class="button {{ $tab==='waiting'?'':'secondary' }}" href="{{ route('admin.back-in-stock') }}">Con recordatorios pendientes</a> <a class="button {{ $tab==='all'?'':'secondary' }}" href="{{ route('admin.back-in-stock',['tab'=>'all']) }}">Todos los regresos</a></nav>
<form class="panel" method="get"><input type="hidden" name="tab" value="{{ $tab }}"><label>Buscar artista o disco<input type="search" name="q" maxlength="120" value="{{ request('q') }}"></label><button class="button">Buscar</button></form>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<p>{{ $rows->total() }} discos · {{ $tab==='waiting'?'Solo avisos confirmados pendientes de envío.':'Incluye regresos sin correos asociados y discos disponibles con avisos registrados.' }} Los recordatorios no se envían automáticamente.</p>
<section class="panel table-wrap"><table><thead><tr><th>Disco</th><th>Formato</th><th>Disponible en</th><th>Desde</th><th>Regreso detectado</th><th>Correos registrados</th><th>Pendientes confirmados</th><th>Acciones</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td><strong>{{ $row->artist }}</strong><br>{{ $row->title }}</td><td>{{ $row->format==='cd'?'CD':'Vinilo' }}</td><td>{{ $row->stores }} {{ $row->stores==1?'tienda':'tiendas' }}</td><td>{{ $row->price?'$'.number_format($row->price,2,'.',','):'Ver tiendas' }}</td><td>{{ $row->returned_at?\Carbon\Carbon::parse($row->returned_at)->format('d/m/Y H:i'):'Disponible ahora' }}</td><td>{{ $row->registered??0 }}</td><td>{{ $row->waiting??0 }}</td><td><a class="button secondary" href="{{ route('admin.back-in-stock.review',[$row->album_id,$row->format]) }}">{{ $row->waiting?'Revisar y enviar':'Ver detalle' }}</a></td></tr>
@empty<tr><td colspan="8">{{ $tab==='waiting'?'No hay discos disponibles con recordatorios confirmados pendientes.':'Todavía no hay regresos para mostrar.' }}</td></tr>@endforelse
</tbody></table></section>{{ $rows->links('pagination') }}
@endsection

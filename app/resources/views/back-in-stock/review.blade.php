@extends('layout')
@section('title','Revisar recordatorios · SoloDiscos')
@section('content')
<p><a href="{{ route('admin.back-in-stock') }}">← De Regreso</a></p><h1>{{ $album->artist }} — {{ $album->title }}</h1><p>{{ $format==='cd'?'CD':'Vinilo' }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif @error('reminders')<p role="alert">{{ $message }}</p>@enderror
<section class="panel"><h2>Disponibilidad actual</h2>@forelse($offers as $offer)<p><strong>{{ $offer->store->name }}</strong> · {{ $offer->currency }} {{ number_format($offer->price,2,'.',',') }}</p>@empty<p>Ya no hay ofertas vigentes. No se enviarán recordatorios.</p>@endforelse<a href="{{ \App\Services\AlbumUrl::route([$album,$format]) }}" target="_blank" rel="noopener">Ver ficha pública ↗</a></section>
<section class="panel"><h2>Personas esperando este disco</h2><p>{{ $recipients->total() }} correos confirmados pendientes. El envío se realiza en grupos de hasta 20 y vuelve a comprobar el stock y las bajas.</p>
<ul>@forelse($recipients as $recipient)<li>{{ $recipient->email }} · Confirmado el {{ $recipient->confirmed_at->format('d/m/Y') }}</li>@empty<li>No hay correos confirmados pendientes.</li>@endforelse</ul>@if($recipients->total()>20)<p>Se muestran los primeros 20 pendientes. Después de enviarlos podrás revisar el siguiente grupo.</p>@endif
@if($offers->isNotEmpty() && $recipients->total())<form method="post" action="{{ route('admin.back-in-stock.send',[$album,$format]) }}">@csrf<p>Se enviará el mensaje «¡Tu disco está disponible!» con un enlace a la ficha y la opción de cancelar el aviso.</p><button class="button" type="submit">Enviar {{ min(20,$recipients->total()) }} recordatorios ahora</button></form>@endif
</section>
@endsection

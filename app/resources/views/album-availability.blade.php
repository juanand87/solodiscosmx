<section class="album-availability" aria-label="Disponibilidad del disco">
@if($availabilityHistory)
<div class="section-heading"><h2>Antes disponible en estas tiendas</h2></div>
<div class="availability-history-head" aria-hidden="true"><span>Tienda</span><span>Último precio</span><span>Última vez disponible</span></div>
@foreach($availabilityHistory as $row)
<article class="availability-history-row">
<div class="availability-store">@if($row['store']->logo_url)<img src="{{ $row['store']->logo_url }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif<strong>{{ $row['store']->name }}</strong></div>
<div><small>Último precio</small><strong class="availability-old-price">{{ $row['currency']==='MXN'?'$':$row['currency'].' ' }}{{ number_format($row['price'],2,'.',',') }}</strong></div>
<div><small>Última vez disponible</small><span>{{ $row['at']->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</span></div>
</article>
@endforeach
<p class="muted availability-history-note">Precios anteriores, solo como referencia. Las fechas indican cuándo vimos disponibilidad; no confirman una venta.</p>
@endif
<div class="availability-alert"><div><h2>¿Lo quieres en tu colección?</h2><p>Te avisamos por correo cuando esté nuevamente disponible.</p></div>
<details @if($errors->has('availability') || $errors->has('email') || $errors->has('privacy')) open @endif><summary class="button">Avísame cuando vuelva</summary>
<form method="post" action="{{ route('availability.subscribe',[$album,$format]) }}" class="availability-alert-form">@csrf
<label>Tu correo electrónico<input type="email" name="email" autocomplete="email" required maxlength="254" placeholder="tu@correo.cl"></label>
<div hidden aria-hidden="true"><label>Sitio web<input name="website" tabindex="-1" autocomplete="off"></label></div>
<label class="availability-consent"><input type="checkbox" name="privacy" value="1" required> Quiero recibir este aviso y acepto el uso de mi correo según la <a href="{{ route('policies.show','privacidad') }}">política de privacidad</a>.</label>
<label class="availability-consent"><input type="checkbox" name="newsletter" value="1"> También quiero suscribirme a noticias y novedades de SoloDiscos. <small>Opcional. Puedes darte de baja cuando quieras.</small></label>
<button class="button" type="submit">Activar aviso por correo</button><small>Confirma el enlace que enviaremos a tu correo. Puedes cancelar el aviso cuando quieras.</small>
</form></details>
@if(session('availability_status'))<p role="status">{{ session('availability_status') }}</p>@endif
@foreach(['availability','email','privacy','website'] as $field)@error($field)<p role="alert">{{ $message }}</p>@enderror @endforeach
</div></section>

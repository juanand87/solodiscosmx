@extends('layout')
@section('title','Contacto · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('policies.css') }}?v=2">
<div class="contact-layout"><header class="policy-header"><span class="eyebrow">ESTAMOS PARA AYUDARTE</span><h1>Conversemos</h1><p class="policy-intro">Envíanos tus consultas, correcciones o comentarios sobre SoloDiscos.</p></header>
<div class="contact-grid"><section class="panel contact-form-panel"><h2>Escríbenos</h2>
<form method="post" action="{{ route('contact.send') }}">@csrf
<div class="contact-field-pair"><label for="contact-name">Nombre<input id="contact-name" name="name" maxlength="100" autocomplete="name" required value="{{ old('name') }}"></label><label for="contact-email">Correo electrónico<input id="contact-email" name="email" type="email" maxlength="254" autocomplete="email" required value="{{ old('email') }}"></label></div>
<label for="contact-topic">Motivo<select id="contact-topic" name="topic" required>@foreach($topics as $key=>$label)<option value="{{ $key }}" @selected(old('topic','general')===$key)>{{ $label }}</option>@endforeach</select></label>
<label for="contact-message">Mensaje<textarea id="contact-message" name="message" rows="7" minlength="10" maxlength="6000" required placeholder="Cuéntanos cómo podemos ayudarte. Si necesitas corregir un disco, incluye el enlace.">{{ old('message') }}</textarea></label>
<div class="contact-honeypot" aria-hidden="true"><label>Sitio web<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
<label class="contact-consent"><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))><span>He leído <a href="{{ route('policies.show','privacidad') }}">Privacidad y cookies</a> y acepto el uso de mis datos para responder esta consulta.</span></label>
<button class="button" type="submit">Enviar mensaje</button><p class="contact-privacy-note">No incluyas contraseñas, datos bancarios ni números de tarjetas. Tu mensaje es privado y no se publica en el sitio.</p>
</form></section><aside class="panel contact-details"><span class="eyebrow">CONTACTO DIRECTO</span><h2>solodiscos.com.mx</h2><p>Recibimos los mensajes en <strong>{{ config('contact.recipient') }}</strong>.</p><p>Para consultar una compra, un envío o una devolución, contacta al vendedor que procesó tu pedido.</p><p>Si reportas un problema de seguridad, describe lo ocurrido sin adjuntar claves ni datos de otras personas.</p><a href="{{ route('catalog') }}">Volver al catálogo</a></aside></div></div>
@endsection

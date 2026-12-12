<!doctype html><html lang="es"><body style="font-family:Arial,sans-serif;color:#172638;max-width:600px;margin:auto;padding:28px">
<p><strong>solodiscos.com.mx</strong></p><h1>{{ $confirmation?'Confirma tu aviso':'¡Tu disco está disponible!' }}</h1>
<p>{{ $disc }} · {{ $formatLabel }}</p>
<p>{{ $confirmation?'Te avisamos por correo cuando esté nuevamente disponible. Confirma que solicitaste este aviso.':'Encontramos una oferta disponible para este disco. Revisa la tienda, edición, condición y precio antes de comprar; el stock puede cambiar.' }}</p>
<p><a href="{{ $actionUrl }}" style="display:inline-block;padding:14px 22px;background:#c7ee70;color:#172638;border-radius:8px">{{ $confirmation?'Confirmar aviso':'Ver disponibilidad' }}</a></p>
@if($confirmation)<p>Si no lo solicitaste, ignora este correo. El enlace de confirmación vence en 48 horas.</p>@endif
@if($confirmation && $alert->newsletter_requested_at)<p>También elegiste recibir noticias y novedades de SoloDiscos. Al confirmar activas esta suscripción opcional.</p>@endif
<p><a href="{{ $cancelUrl }}">Cancelar este aviso</a></p><p>SoloDiscos compara precios. La compra se realiza directamente en cada tienda.</p>
</body></html>

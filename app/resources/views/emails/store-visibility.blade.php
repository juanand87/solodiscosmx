<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Visibilidad de su tienda en SoloDiscos</title></head>
<body style="margin:0;background:#f3f6f1;color:#17251e;font-family:Arial,sans-serif;font-size:16px;line-height:1.6">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:white;border-radius:16px"><tr><td style="padding:28px">
<p style="font-size:25px;font-weight:bold;margin-top:0">solodiscos.com.mx<span style="color:#80a625">●</span></p>
<p>Hola, equipo de <strong>{{ $data['store_name'] }}</strong>:</p>
<p>SoloDiscos conecta a coleccionistas y amantes de la música con discos, comparaciones de precios y tiendas donde encontrar su próxima compra.</p>
@if($data['views']>0 || $data['clicks']>0)
<p><strong>¡Sus productos ya están generando interés!</strong></p>
@else
<p><strong>Queremos ayudarles a que más compradores descubran sus discos.</strong></p>
@endif
<p>Durante <strong>{{ \Carbon\Carbon::parse($data['from'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($data['to'])->format('d/m/Y') }}</strong>, estos fueron sus resultados en nuestra plataforma:</p>
<ul style="padding-left:22px">
<li>🔎 <strong>{{ number_format($data['views'],0,'.',',') }} consultas</strong> de fichas donde aparecieron sus productos.</li>
<li>🖱️ <strong>{{ number_format($data['clicks'],0,'.',',') }} clics</strong> directamente hacia su tienda.</li>
@if($data['top_title'])<li>💿 <strong>{{ $data['top_title'] }}</strong>, su producto que generó más clics (<strong>{{ number_format($data['top_clicks'],0,'.',',') }}</strong>).</li>@endif
</ul>
@if($data['measured_from'])<p style="font-size:13px;color:#59675e">Medición disponible desde el {{ \Carbon\Carbon::parse($data['measured_from'])->format('d/m/Y') }} dentro del período indicado.</p>
@else<p style="font-size:13px;color:#59675e">La medición todavía no tiene un período disponible para esta tienda.</p>@endif
<div style="background:#f0f6e8;border-left:4px solid #85aa32;padding:16px;border-radius:8px">
<p style="margin-top:0"><strong>Actualmente, su tienda tiene un {{ $notice->visibility_percent }}% de visibilidad en SoloDiscos.</strong></p>
<p style="margin-bottom:0">Al registrar este aviso, <strong>{{ number_format($data['visible_products'],0,'.',',') }} de {{ number_format($data['eligible_products'],0,'.',',') }} publicaciones aptas</strong> estaban visibles en el catálogo público. Las demás permanecen en su catálogo privado. Esta cantidad puede cambiar al actualizarse el catálogo.</p>
</div>
@if(config('store-portal.show_agreement'))
<p><strong>Imaginen las oportunidades de llegar a nuevos compradores con todo su catálogo apto disponible.</strong></p>
<h2 style="font-size:21px;line-height:1.3">Más visibilidad, más oportunidades de venta</h2>
<p>Al incorporarse al Programa de Tiendas Asociadas podrán acceder a:</p>
<ul style="padding-left:22px"><li>Visibilidad del <strong>100% de su catálogo apto</strong>.</li><li>Exposición de todo su catálogo apto ante compradores interesados en vinilos y CDs.</li><li>Estadísticas sobre el interés que generan sus productos.</li><li>Herramientas de comparación y oportunidades de precio.</li><li>Tráfico directo hacia su propia tienda online.</li></ul>
<h2 style="font-size:21px;line-height:1.3">Sin mensualidades. Solo pagan por resultados.</h2>
<p>No existen costos fijos ni permanencia mínima. Únicamente se aplica una comisión del <strong>4% sobre los productos vendidos y pagados cuya venta sea atribuible de forma acreditada a SoloDiscos</strong>, según las condiciones del programa.</p>
<p>Sus clientes seguirán comprando y pagando directamente en su tienda.</p>
<p><strong>Nosotros conectamos sus discos con potenciales compradores. Ustedes mantienen el control de sus ventas.</strong></p>
<p style="text-align:center;margin:28px 0"><a href="{{ $data['program_url'] }}" style="display:inline-block;background:#194c32;color:white;text-decoration:none;font-size:15px;font-weight:bold;padding:16px 20px;border-radius:9px">RECUPERAR EL 100% DE VISIBILIDAD</a></p>
<p style="font-size:13px">El enlace permite revisar el plan y el acuerdo; no activa la asociación automáticamente. Si todavía no tienen una cuenta, pueden registrarse con un correo del dominio de su tienda.</p>
@endif

<p>Sigamos haciendo crecer juntos el mercado de la música en México.</p>
<p><strong>Equipo SoloDiscos México</strong><br><a href="https://solodiscos.com.mx" style="color:#194c32">solodiscos.com.mx</a></p>
<p style="font-size:12px;color:#59675e;border-top:1px solid #dfe5dc;padding-top:16px">Las estadísticas corresponden a la actividad registrada en SoloDiscos y no representan ventas confirmadas ni personas únicas. Se filtran bots conocidos, sesiones autenticadas del administrador y del portal, y repeticiones rápidas.</p>
</td></tr></table></td></tr></table></body></html>

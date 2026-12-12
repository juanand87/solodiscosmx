Hola, equipo de {{ $data['store_name'] }}:

@if($data['views']>0 || $data['clicks']>0)
¡Sus productos ya están generando interés!
@else
Queremos ayudarles a que más compradores descubran sus discos.
@endif

Durante {{ $data['from'] }} al {{ $data['to'] }} registramos {{ $data['views'] }} consultas de fichas donde aparecieron sus productos y {{ $data['clicks'] }} clics hacia su tienda.
@if($data['measured_from'])
Medición disponible desde {{ $data['measured_from'] }} dentro del período indicado.
@else
La medición todavía no tiene un período disponible para esta tienda.
@endif
@if($data['top_title'])
Producto con más clics: {{ $data['top_title'] }} ({{ $data['top_clicks'] }}).
@endif

Actualmente, su tienda tiene un {{ $notice->visibility_percent }}% de visibilidad en SoloDiscos: {{ $data['visible_products'] }} de {{ $data['eligible_products'] }} publicaciones aptas estaban visibles al registrar el aviso. Esta cantidad puede cambiar al actualizarse el catálogo.

@if(config('store-portal.show_agreement'))
Más visibilidad, más oportunidades de venta.
Al incorporarse al Programa de Tiendas Asociadas recuperan el 100% de visibilidad de su catálogo apto y acceden a estadísticas, herramientas de comparación y oportunidades de precio.

Sin mensualidades ni permanencia mínima. Comisión del 4% sobre productos vendidos y pagados cuya venta sea atribuible de forma acreditada a SoloDiscos, según las condiciones del programa. Sus clientes compran y pagan directamente en su tienda.

RECUPERAR EL 100% DE VISIBILIDAD:
{{ $data['program_url'] }}

El enlace permite revisar el plan y el acuerdo; no activa la asociación automáticamente. Si no tienen cuenta, pueden registrarse con un correo del dominio de su tienda.
@endif


Equipo SoloDiscos México
https://solodiscos.com.mx

Las consultas y los clics no representan ventas confirmadas ni personas únicas. Se filtran bots conocidos, sesiones autenticadas del administrador y del portal, y repeticiones rápidas.

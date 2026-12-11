# SoloDiscos MX

Versión mexicana basada en SoloDiscos.cl. Repositorio: https://github.com/juanand87/solodiscosmx.git. La instalación local usa la base independiente `solodiscosmx` y el puerto 8001 para convivir con la versión chilena.

La base inicial es una copia completa de `solodiscos` (estructura y datos); conserva el catálogo y la configuración de Chile hasta su adaptación a México. El respaldo y los datos permanecen fuera de Git. Conservar la clave `APP_KEY` original al importar esta réplica: hay campos cifrados que dependen de ella. Las sesiones y cachés de MX usan nombres propios.

## Moneda de la versión mexicana

La moneda predeterminada y los filtros de descuentos, rankings, comparaciones, SEO, búsquedas y API móvil son MXN. Los importes mexicanos conservan dos decimales y usan separadores como `1,175.50`; los datos estructurados y las respuestas API también conservan centavos. La moneda declarada por una fuente externa no se convierte ni se cambia por defecto: los conectores específicos de sitios chilenos siguen identificando sus importes reales como CLP.

La migración `2026_12_10_200000_use_mexican_market_currency` cambia el valor predeterminado de las tiendas a MXN y corrige las etiquetas CLP de precios e históricos de las tiendas Shopify mexicanas verificadas `vinilo33.mx`, `ballenarecords.com` y `topicashop.com`. Sus catálogos públicos declaran MXN; esta corrección no modifica los importes numéricos ni convierte divisas, ni afecta a otras tiendas o publicaciones USD/EUR. Incluye históricos CLP cuando la oferta ya fue actualizada a MXN. Cierra el seguimiento de descuentos afectado para reconstruirlo con la identidad monetaria correcta en la siguiente extracción.

## Mixup: CDs y vinilos nuevos en VTEX

En administración seleccionar **Mixup · VTEX**, con URL `https://www.mixup.com` (sin parámetros). Al guardar se configura MXN y condición **Nuevo**, según la política de esta versión. El conector recorre exclusivamente los departamentos CD y Vinil, conserva las variantes como ofertas separadas y obtiene artista y álbum del patrón `Álbum - (Formato) - Artista` o `Álbum Formato - Artista`. También admite `Álbum - Artista` cuando existe un único separador y el departamento informa el formato. Conserva los guiones internos; títulos sin separación verificable quedan pendientes y despublicados. No usa la marca MIXUP/Importado como artista. Las correcciones manuales y las identificaciones confirmadas vigentes se conservan.

El conector usa la búsqueda pública Intelligent Search de VTEX, con ventanas de hasta 50 páginas de 100 productos. Divide los departamentos por rangos de precio disjuntos, en centavos, y comprueba los totales. Cuando hay entre 5.001 y 10.000 productos al mismo precio, recorre mitades disjuntas desde ambos extremos del orden alfabético; comprueba los identificadores para detectar solapamientos. Cada división o página guarda su avance en la extracción y continúa mediante el trabajador/cron habitual. No requiere un navegador. Si cambian los totales, aparecen identificadores repetidos, faltan datos o hay más de 10.000 productos al mismo precio, detiene el recorrido conservando las ofertas ausentes para revisión. No concilia ausencias hasta terminar ambos departamentos. El catálogo es grande: la primera extracción necesita muchos lotes. Si los precios cambian durante el recorrido puede ser necesario reiniciarlo.

Usa el precio vigente del vendedor principal, no mensualidades ni precio de lista; mantiene preventas y disponibilidad de origen. Las cantidades genéricas de VTEX (por ejemplo 100 o 99999) no se guardan como inventario físico. Los códigos de catálogo alfanuméricos no se interpretan como GTIN. Como en los demás conectores, omite agotados nunca registrados y actualiza los agotados conocidos. El recorrido consulta precios de 0 a 999.999,99 MXN y muestra al terminar cuántos registros del departamento quedaron fuera de ese catálogo consultable. Una diferencia superior al 5% detiene el recorrido para revisión. No estima ventas por la desaparición de una oferta de este catálogo; la verificación individual de agotados conocidos sigue disponible.

Los errores temporales de Mixup (HTTP 408, 429, 500, 502, 503, 504 o conexión interrumpida) conservan el lote pendiente y programan hasta tres reintentos, después de 1, 3 y 10 minutos. Un lote correcto reinicia ese contador. No se reintentan automáticamente bloqueos 403 ni errores de validación del catálogo. Tras agotar los reintentos, o para una ejecución antigua fallida con HTTP 500, el botón Extraer retoma la última ejecución de Mixup si tiene un avance válido: conserva el contador importado, los identificadores y el cursor. No crea otra ejecución desde cero en ese caso. El trabajador o cron debe seguir activo para atender las esperas.

Despliegue: actualizar desde Git y ejecutar `php artisan queue:restart` desde `app/` si hay trabajadores permanentes. No requiere migraciones. Registrar o editar la tienda con esta plataforma y ejecutar la extracción; no seleccionar Shopify ni WooCommerce.

## Revancha: artista y álbum en Shopify

Registrar con plataforma **Shopify**, URL `https://revanchadf.com` y moneda **MXN**. La adaptación usa `vendor` como artista y el título original del producto como álbum, conservando los guiones internos y evitando añadir el nombre de la variante al álbum. Las variantes siguen siendo ofertas independientes. Solo se aplica al dominio de Revancha; otras tiendas mantienen sus reglas.

Después de actualizar el código, volver a ejecutar la extracción de la tienda para corregir las asociaciones automáticas anteriores. Se conservan las correcciones manuales y las identificaciones confirmadas vigentes. Si falta el artista, la oferta queda pendiente de identificación. No requiere migraciones; reiniciar los trabajadores con `php artisan queue:restart` desde `app/` si están ejecutándose.

Los géneros de `product_type` no se interpretan como formatos. Se mantiene la prioridad habitual: detectar CD/vinilo en el producto, revisar las categorías configuradas y aplicar el respaldo elegido en la tienda. No se presupone que todo el catálogo sea vinilo ni se inventan cantidades de stock.

## 99 Records: adaptación automática de WooCommerce

Registrar con plataforma **WooCommerce** y dirección `https://99-records.com`, sin agregar una plataforma o sección distinta. La adaptación obtiene el artista de un atributo explícito `Artista`/`Artist` o de la ficha pública del producto, dentro del resumen correspondiente al título del álbum. No toma artistas de productos relacionados, no interpreta un SKU interno como GTIN y deja sin publicar identidades ambiguas. Mantiene el precio vigente, MXN con centavos y el stock informado por WooCommerce; separa libros, accesorios y otros productos excluidos de CDs y vinilos. El recorrido se divide en lotes pequeños con continuación mediante la cola.

Se comprobaron las páginas visibles y la separación artista/álbum; la consulta automática directa de páginas de tienda y producto devolvió HTTP 403. La integración completa en vivo queda pendiente de que 99 Records permita el acceso del servidor o proporcione un feed acordado. No se sortean bloqueos. Si responde 403, la extracción falla con un mensaje explícito y conserva las publicaciones anteriores. Las pruebas del adaptador usan respuestas WooCommerce simuladas y una ficha mínima basada en los campos observados, no una extracción completa de producción.

Después de respaldar la base del hosting y actualizar desde Git, ejecutar en `app/`: `php artisan migrate --force`, `php artisan optimize:clear` y `php artisan queue:restart`. Volver a extraer las tiendas mexicanas para renovar clasificaciones e históricos.

## Formato de respaldo por tienda

En alta y edición de tiendas, «Formato de respaldo» permite elegir detección automática, CD o vinilo cuando no hay evidencia del formato. Se conserva el formato explícito del producto, los casos contradictorios, las exclusiones de accesorios y las correcciones manuales. Al cambiar el respaldo, se revisan los productos sin formato y los clasificados antes con ese respaldo, sin generar movimientos de precio o stock. Volver a detección automática retira el respaldo de esos productos. Aplicar `php artisan migrate --force` desde `app/` después de actualizar el código.

## Formato por categoría

En «Formato de respaldo», elegir «Identificar formato por categoría» y completar «Categorías de CDs» y «Categorías de vinilos», con nombres o slugs exactos, uno por línea. Las listas no pueden compartir una categoría después de normalizar tildes, mayúsculas y guiones. Se conservan los formatos explícitos, las correcciones manuales y los productos excluidos. Sin formato explícito, coincidir con ambas listas deja el producto sin especificar para revisión. La prioridad es: detección automática a partir de los datos del producto, categorías configuradas y formato de respaldo final. Este respaldo se aplica también cuando la tienda no informa categorías. Las contradicciones requieren revisión y no se resuelven con el respaldo. La condición nuevo/usado es independiente. Al guardar una tienda en modo categorías se revisan las publicaciones automáticas existentes, incluso si no cambian las opciones, sin simular movimientos de precio o stock. Aplicar `php artisan migrate --force` desde `app/` tras actualizar.

WooCommerce aporta categorías, Bsale la colección consultada y Shopify solo la colección que se recorre expresamente. El catálogo Shopify general y `/collections/all` no permiten deducir todas las colecciones de cada producto. Las etiquetas no se usan como categorías de estas reglas.

## Ballena Records: páginas cortas en Shopify

Registrar la tienda con `https://ballenarecords.com`, sin `/collections/all`. Su catálogo público puede devolver menos de 100 productos en una página intermedia: se comprobó una segunda página de 85 seguida de otra de 100. La opción `scraping.shopify_catalogs` hace que esta tienda continúe hasta una página vacía, con límite de páginas y control de identificadores repetidos antes de inferir ausencias. Actualizar el código, ejecutar `php artisan config:clear` desde `app/` y volver a extraer. No requiere migraciones. Los productos sin stock que no se habían importado se siguen omitiendo; el total público no equivale al total de ofertas publicables.

## CDManía: conector específico para Next.js / NestJS

La plataforma `cdmania` consulta la API pública que utiliza `https://cdmania.cl`, con el identificador de esa tienda fijado en `CdmaniaCatalog`. No es un conector universal para Next.js ni NestJS. El dominio con `www` se normaliza al dominio final sin `www`. Para incorporarla después de actualizar el código, ejecutar desde `app/`:

```bash
php artisan stores:add-cdmania --scrape
```

El comando evita duplicados, incorpora el logo de la cabecera y deja la primera extracción en cola. El cron habitual o «Procesar pendientes» la atiende. No requiere migraciones: `stores.platform` ya admite la nueva etiqueta. También puede seleccionarse «CDManía · Next.js / NestJS» en la edición de la tienda. Mantener la condición en identificación automática: el catálogo combina nuevos y usados.

Se recorren lotes de 100 con `vendorId`, `offset` y total comprobados. Los productos de otro vendedor, páginas truncadas o identificadores repetidos detienen el recorrido antes de inferir desapariciones. Se usan los campos públicos de artista, álbum, formato, condición, precio vigente en CLP, imagen, descripción, identificadores y cantidades de stock. El precio reducido sigue el `salePrice` vigente mostrado por la web; no se fabrica un descuento histórico. Las reducciones y reposiciones pasan por el mismo registro de movimientos que las otras plataformas. Un disco agotado previamente conocido se despublica; un agotado nunca importado no cuenta como novedad ni venta.

El conector construye una lista explícita de campos permitidos y descarta la relación original del vendedor y sus configuraciones. No persistir ni registrar respuestas completas de esta API. El registro inicial puede contener únicamente la línea base; no reconstruye ventas anteriores ni activa plugins o acuerdos comerciales.

### Opiniones y suscriptores de novedades

La invitación se abre únicamente al pulsar un enlace de producto hacia una tienda (`/ir/{offer}`), nunca al cargar una ficha: valoración de 1 a 5 y comentario. «No opinar y ver producto», cerrar o Escape continúan al producto; «Enviar y ver producto» lo hace después de guardar correctamente. Se conserva el enlace de salida medido para registrar el clic y la atribución. Si el servicio de invitación no responde o la sesión no es elegible, se continúa sin bloquear la visita. La casilla opcional «Avísame cuando haya nuevos discos, descuentos y ofertas» muestra el correo y permite también «Solo suscribirme», sin valoración ni comentario. Rechazar o cerrar no guarda una opinión ni una suscripción. Se recuerda que la invitación se mostró mediante `localStorage`; al responder o rechazar también se establece una cookie cifrada. No se vuelve a solicitar en ese navegador mientras se conserve ese estado; otro dispositivo o borrar el almacenamiento puede mostrarla de nuevo. Administradores y sesiones del portal no reciben la invitación.

Compartir es independiente de la evaluación: no aparece automáticamente al enviar, rechazar ni regresar de una tienda. En las páginas públicas hay un botón flotante discreto «Compartir», visible solo hasta 640 px y separado del borde seguro del teléfono. Al pulsarlo muestra WhatsApp, Facebook, Instagram y copiar enlace. Instagram utiliza el menú nativo del teléfono; si no está disponible, permite copiar el enlace. No se comparten comentarios ni correos. Se descartan los avisos pendientes de compartir creados por versiones anteriores.

El pie enlaza a `/opiniones`, que publica únicamente comentarios aprobados, anónimos y escapados como texto. `/admin/opiniones` permite publicar u ocultar. `/admin/suscriptores` lista activos y bajas, exporta activos a CSV y permite dar de baja. Los correos de suscriptores se cifran con `APP_KEY`; su hash evita duplicados. La fecha y versión del consentimiento se guardan por separado de las opiniones. No se inventan valoraciones, no se reutilizan correos del portal y no se envían campañas automáticamente.

Despliegue: ejecutar `php artisan migrate --force`, `php artisan route:clear` y `php artisan view:clear` tras actualizar todos los archivos. La migración `2026_11_28_230000_create_community_feedback` crea las dos tablas nuevas. Conservar `.env` y `APP_KEY`. Las futuras campañas deben incluir el enlace firmado de baja generado con `URL::signedRoute('newsletter.unsubscribe', $subscriber)`; también está disponible en administración. Abrir el enlace presenta una confirmación y el POST firmado hace efectiva la baja. Si se usa un servicio externo para campañas, sus bajas deben sincronizarse antes de volver a exportar o enviar; todavía no existe esa integración.

## Integración de tiendas con WooCommerce

Cada cuenta verificada dispone de **Integración** en `/tiendas/integracion`: descarga del plugin, generación de clave mostrada una sola vez, reemplazo, revocación y ventas por período. La clave se guarda en SoloDiscos únicamente como SHA-256, queda vinculada a la tienda y su dominio y deja de funcionar si la tienda se desactiva o cambia de dominio. Cada tienda solo ve sus datos. El administrador dispone de **Ventas integradas** en `/admin/ventas-integradas`.

El plugin instalable está en `app/integrations/solodiscos-woocommerce.zip`; sus fuentes y manual están en `app/integrations/solodiscos-woocommerce/`. Para regenerar el ZIP en PowerShell: `Compress-Archive -LiteralPath app/integrations/solodiscos-woocommerce -DestinationPath app/integrations/solodiscos-woocommerce.zip -Force`. El destino del plugin es `https://www.solodiscos.cl`; no hay una dirección configurable que pueda recibir la clave por error. Usa APIs CRUD de WooCommerce y declara compatibilidad HPOS. Requiere WordPress 6.4+, PHP 7.4+ y WooCommerce 8.5+.

`POST /api/v1/woocommerce/orders` recibe snapshots de pedidos, con autenticación Bearer y límite de 120 solicitudes/minuto por clave. Se actualiza por tienda e ID y se ignoran versiones antiguas. `GET /api/v1/woocommerce/summary` conserva el resumen original para plugins anteriores. No hay sesión web ni exclusiones generales de CSRF en la API; las acciones del portal sí requieren sesión verificada y CSRF.

Desde el plugin 1.2.0 la sincronización conserva únicamente pedidos **atribuidos a SoloDiscos**. El portal y el administrador muestran ese total por fecha de creación UTC, excluyendo cancelados, fallidos y eliminados; incluye impuestos y envío, devoluciones, neto, unidades netas y ticket promedio neto, separados por moneda. Las devoluciones corrigen el período del pedido original. No se transmiten nombres, correos, direcciones, medios de pago ni líneas de productos. Sin datos sincronizados no se presume ausencia de ventas.

El plugin **1.2.0** muestra únicamente cuatro indicadores: **Clics en productos**, **Ventas** atribuidas, **Conversión** (pedidos atribuidos / clics × 100) y **Monto vendido** (neto de devoluciones, por moneda). El panel usa `GET /api/v1/woocommerce/dashboard`, con consultas acotadas sin generar listas de poca disponibilidad/reposición. El botón **Ventas desde solodiscos.cl** consulta `GET /api/v1/woocommerce/attributed-orders`, paginado de 20 en 20 y limitado a pedidos pagados atribuidos de la tienda autenticada. Cada pedido enlaza al editor local de WooCommerce mediante `get_edit_order_url()`, compatible con HPOS y almacenamiento clásico. La configuración queda plegada y un enlace permite abrir el portal completo.

La atribución requiere activar **WooCommerce → Ajustes → Avanzado → Características → Atribución de pedidos**. Los enlaces salientes a tiendas WooCommerce agregan `utm_source=solodiscos.cl`, `utm_medium=referral`, `utm_campaign=catalogo`; conservan producto, variación y fragmento. El plugin lee el origen nativo UTM/referral del pedido, aceptando únicamente `solodiscos.cl`/`www.solodiscos.cl`. No instala cookies adicionales ni modifica el consentimiento de WooCommerce. El modelo es el de sesión nativo; no se atribuyen pedidos históricos sin evidencia ni se promete recuperar ventas bloqueadas por el navegador. La nueva columna nullable `store_orders.attributed_to_solodiscos` distingue datos antiguos desconocidos; clientes anteriores no borran el indicador al reenviar snapshots sin ese campo. Al actualizar el plugin se reimporta el historial para recuperar atribuciones existentes. Ventas atribuidas y clics del panel se consultan con el mismo calendario **America/Santiago**; las fechas de los pedidos se almacenan en UTC.

Action Scheduler en WooCommerce envía los cambios, reintenta fallos e importa el historial en lotes de 50 pedidos. Debe funcionar el cron de WordPress. La pantalla muestra último envío y errores; las tareas pendientes/fallidas se revisan en WooCommerce → Estado → Acciones programadas. Reimportar el historial permite recuperar fallos sin duplicar ventas. El manual describe eliminaciones, reembolsos y conservación de datos al desconectar.

Despliegue: subir también `app/integrations/` y ejecutar desde `app/`: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan migrate --force`, `php artisan config:cache`. Conservar el `.env` de producción. Desplegar el receptor antes de instalar/actualizar el ZIP en las tiendas (WordPress permite reemplazar la versión instalada conservando la clave). Validación local: pruebas `StoreIntegrationTest`, `EngagementTest`, `StorePortalTest`, `SeoTest`, `php app/integrations/tests/plugin-smoke.php` y `php app/integrations/tests/plugin-render.php` desde la raíz. Las pruebas del plugin usan dobles; queda pendiente validar el ciclo completo en un WordPress/WooCommerce real con HPOS y almacenamiento clásico. Prueba manual: con atribución activada, entrar a la tienda desde un botón público de SoloDiscos en una sesión nueva, comprar con el método de prueba y marcar pagado; comprobar origen en el pedido, su aparición en Ventas desde solodiscos.cl y el enlace al editor. Repetir con una compra directa en otra sesión: no debe atribuirse. Un reembolso parcial debe reducir el monto; reimportar no debe duplicar pedidos. La configuración del servidor debe reconocer HTTPS y permitir el encabezado Authorization en `/api/v1/woocommerce/*`.

Las fuentes evaluadas que se dejaron para una etapa posterior están guardadas en [tiendas-pendientes.json](tiendas-pendientes.json), con plataforma, motivo y observaciones para retomar su integración. No se encolan ni se agregan a la base como tiendas activas.

## Diseño del sitio

El catálogo permite mostrar 25, 50, 100 o 250 discos por página. Las fichas incluyen un botón visible para volver al catálogo al principio y al final; se conservan página, filtros, orden, tamaño de página y posición de desplazamiento. La URL de regreso se limita al catálogo local. Los logos tienen flechas, avance automático y pausa; los banners avanzan cada seis segundos. Se respeta la preferencia de movimiento reducido y se detiene la reproducción al ocultarse la pestaña. El acceso administrativo permanece en `/admin` y `/login`, sin botón en la navegación pública.

La portada incluye una fotografía editorial original, un carrusel de tres banners con controles de pausa y navegación, una franja de tiendas, tarjetas de discos con sus portadas reales, filtros y ordenación por artista, cantidad de tiendas o actualización reciente. Los banners inferiores llevan a CDs o vinilos. La ficha mantiene las ofertas y descripciones de cada vendedor, con un diseño adaptado a móvil.

La imagen propia fue generada con la herramienta integrada de imágenes. Original: `app/public/images/vinyl-editorial.png`; versión web optimizada: `app/public/images/vinyl-editorial.jpg`; prompt: `design/banner-prompt.txt`. Las otras portadas y logos siguen procediendo del catálogo importado. Los textos de banners son HTML y se editan en `app/resources/views/storefront/hero.blade.php`. El diseño público vive en `app/public/storefront.css` y el carrusel en `app/public/storefront.js`. No se agregaron servicios de pago, suscripciones ni formularios promocionales ficticios.

Verificación del rediseño: 36 pruebas aprobadas; revisión en navegador de los tres banners, búsqueda, ordenación, filtro de formato y ficha con tres tiendas. Se comprobó el ancho de 390 px sin desbordamiento horizontal y se restableció el tamaño del navegador al finalizar. El carrusel se pausa con foco o interacción, permite pausa manual y respeta la preferencia de movimiento reducido. Vista de referencia local: `.local/previews/solodiscos-desktop.jpg`.

Comparador local de CDs y vinilos. Laravel 12, PHP 8.2+, MySQL/MariaDB, vistas Blade y CSS local. Esta versión no utiliza IA ni servicios externos de pago. No necesita Docker ni Redis. Livewire y Tailwind no son dependencias de esta primera implementación.

## Clonar y preparar en otro equipo

Requisitos: Git, PHP 8.2 o superior, Composer y MySQL/MariaDB. Las páginas usan CSS y JavaScript del directorio público, por lo que no es necesario compilar con Node para ejecutar esta versión.

```powershell
git clone https://github.com/juanand87/solodiscosmx.git
cd solodiscosmx/app
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Crea una base MySQL vacía llamada `solodiscosmx` y ajusta los valores `DB_*` en `app/.env` a tu instalación. Después, desde `app/`:

```powershell
php artisan migrate
# Opcional: registrar la primera tienda para empezar a importar.
php artisan db:seed --class=InitialStoreSeeder
```

Desde la raíz, ejecuta `./iniciar-local.ps1` si utilizas XAMPP en `C:\xampp`; para otras instalaciones usa los comandos de «Ejecutar por separado». En el entorno local, la primera visita al administrador desde este equipo permite crear tu usuario. No ejecutes el seeder genérico de Laravel para crear usuarios: contiene únicamente un usuario de ejemplo para desarrollo.

En el hosting, crea el primer administrador desde la Terminal de cPanel, dentro de `app/`, con `php artisan admin:create`. Solicita nombre, correo y contraseña de al menos 12 caracteres con confirmación; la contraseña no se muestra ni se pasa como argumento. Si ya existe un administrador, el comando no crea ni modifica cuentas. Después ingresa en `/login`. El registro web del primer administrador está restringido al entorno local y no se habilita en producción.

El repositorio contiene código, migraciones, pruebas e imágenes del diseño. La configuración `.env`, usuarios, catálogo, historial, colas, cachés, huellas de portadas y respaldos de bases de datos permanecen locales. Para conservar los datos existentes en otra instalación hace falta transferir un respaldo de MySQL por separado. GitHub no inicia ni aloja el servidor PHP o MySQL.

## Abrir el proyecto

1. Inicia MySQL desde XAMPP.
2. Ejecuta `./iniciar-local.ps1` en PowerShell desde esta carpeta. Inicia web, cola de importación y programador; los registros quedan en `.local/`.
3. Abre [SoloDiscos](http://127.0.0.1:8001) o [Administración](http://127.0.0.1:8001/admin).
4. La primera visita al acceso permite crear tu administrador local con una contraseña de al menos 12 caracteres. Al crearlo se cierra el registro. No hay una contraseña administrativa predefinida.

La base es `solodiscosmx` en `127.0.0.1:3306`, usuario `root`, sin contraseña, según la configuración local indicada. Los valores están en `app/.env`, excluido del control de versiones. No publiques esa configuración en producción.

El directorio público del servidor debe ser `app/public`. El `.htaccess` de la raíz impide que Apache exponga código, dependencias o archivos de configuración; para esta instalación abre el puerto 8001 indicado. No uses la raíz del proyecto como directorio público en producción.

En producción, con `APP_URL` configurado en HTTPS, las peticiones HTTP se redirigen a esa dirección antes de iniciar la sesión y verificar CSRF. Esto evita el error 419 al abrir `/login` por HTTP con `SESSION_SECURE_COOKIE=true`. El servidor debe reconocer correctamente las conexiones HTTPS; la instalación local por HTTP se mantiene accesible. La clave `APP_KEY` y los datos de `.env` se conservan al actualizar el código.

## Ejecutar por separado

Desde `app/`, en tres terminales:

```powershell
php artisan serve --host=127.0.0.1 --port=8001
php artisan queue:work --sleep=3 --tries=1 --timeout=1800
php artisan schedule:work
```

El programador revisa cada cinco minutos qué tiendas requieren actualización. Cada tienda tiene un intervalo configurable (48 horas por defecto). Con el equipo apagado no se ejecutan trabajos. En producción se configura el programador con cron y los trabajadores como servicios supervisados.

## GoDaddy y cPanel: extracciones automáticas

En el hosting deben ejecutarse tanto el programador como el trabajador de colas. «Extraer ahora» agrega un trabajo a la cola; si aparece «Esperando al trabajador», el código web funciona pero falta atender esa cola.

`queue:drain` solicita 512 MB de memoria PHP para el proceso CLI y configura el reciclaje del trabajador a 384 MB entre trabajos, con margen antes del límite duro. No cambia el PHP web ni `.env`; respeta un límite existente mayor o ilimitado. Si el hosting impide ampliarlo, informa el error antes de atender la cola. Puede ejecutarse `/usr/local/bin/php -d memory_limit=512M artisan queue:drain --seconds=3600`; la opción `--memory=768` permite solicitar otro presupuesto entre 128 y 2048 MB. El tiempo y el umbral se comprueban entre trabajos: al salir pueden quedar pendientes, que atenderá el siguiente cron. Una extracción interrumpida por un error fatal puede conservar su reserva hasta `retry_after` (1860 segundos por defecto); cuando vuelva a atenderse se marcará fallida por haber agotado su intento y podrá lanzarse de nuevo desde administración. No borrar toda la cola ni repetir las extracciones completadas para recuperar una interrumpida.

El administrador incluye **Procesar pendientes** para iniciar `queue:drain` en segundo plano, sin mantener la página ocupada durante la extracción. Requiere sesión de administrador, CSRF y permite como máximo tres solicitudes por minuto. Comprueba el bloqueo del trabajador y espera una confirmación escrita por el proceso CLI antes de anunciar su inicio. En Linux utiliza un proceso desacoplado y en Windows lo inicia sin ventana visible. Si el hosting deshabilita `proc_open` o rechaza el proceso, muestra el motivo y conserva los trabajos en cola para atenderlos desde Terminal o cron. El registro del arranque está en `storage/logs/queue-button.log`. PHP CLI se detecta automáticamente; si la cuenta requiere una ruta particular, puede indicarse mediante `SCRAPER_CLI_PHP`. No es necesario modificar ni reemplazar `.env` para utilizar la detección automática. Este botón inicia los pendientes del momento; las tareas de cron siguen siendo necesarias para atender futuros trabajos automáticamente.

Después de actualizar el código desde GitHub, desde la carpeta `app/` puedes atender los pendientes manualmente:

```bash
php artisan queue:drain
```

El comando termina cuando no hay trabajos listos o al completar el ciclo de 50 segundos. Ese límite se comprueba **entre trabajos**: una extracción iniciada puede tardar más y termina antes de salir. Un bloqueo del sistema operativo impide que dos ejecuciones de este comando atiendan la cola simultáneamente y se libera incluso si termina PHP. No mantengas además otro `queue:work` manual ejecutándose en paralelo.

En **cPanel → Avanzado → Trabajos de cron**, agrega dos tareas, ambas una vez por minuto (`* * * * *`). Sustituye `USUARIO_CPANEL` y la ruta del proyecto por los valores de tu cuenta. GoDaddy documenta `/usr/local/bin/php` como ruta de PHP para cron; puedes verificar su versión con `/usr/local/bin/php -v` y contrastarla con `php -r 'echo PHP_BINARY, PHP_EOL;'` en Terminal.

Programador de extracciones y lotes de portadas:

```bash
/usr/local/bin/php /home/USUARIO_CPANEL/public_html/solodiscos.cl/app/artisan schedule:run >> /home/USUARIO_CPANEL/public_html/solodiscos.cl/app/storage/logs/scheduler-cron.log 2>&1
```

Trabajador de los trabajos pendientes:

```bash
/usr/local/bin/php /home/USUARIO_CPANEL/public_html/solodiscos.cl/app/artisan queue:drain >> /home/USUARIO_CPANEL/public_html/solodiscos.cl/app/storage/logs/queue-cron.log 2>&1
```

Las tareas respetan la frecuencia configurada por tienda: ejecutar el programador cada minuto no equivale a extraer todas las tiendas cada minuto. Los registros indicados permiten comprobar los errores. El usuario que ejecuta cron debe poder escribir en `storage/` y `bootstrap/cache/`. No hace falta modificar `.env` si la cola ya usa `QUEUE_CONNECTION=database`.

## Tiendas

El panel permite agregar, editar o pausar fuentes, seleccionar plataforma y moneda, configurar frecuencia y condición por defecto. La condición recomendada es “Sin especificar”: solo se usa Nuevo o Usado si hay evidencia o una configuración explícita de la tienda.

Vinilos Por Mayor se registra mediante `php artisan db:seed --class=InitialStoreSeeder`. El dominio definitivo es `https://vinilospormayor.cl` (sin www).

“Extraer ahora” encola el trabajo: debe estar funcionando el trabajador. Puedes también ejecutar `php artisan stores:scrape 1` para encolar la tienda 1. Se evitan duplicados mientras una extracción esté pendiente/en curso. Las extracciones fallidas conservan lo previamente importado y pueden repetirse. Los errores HTTP 429/502/503/504 se reintentan con pausas limitadas.

El panel actualiza automáticamente cada tres segundos sus contadores y las extracciones: tienda, estado, ofertas procesadas en la ejecución, página actual, duración y último avance. Las activas aparecen primero y no desaparecen por el límite del historial reciente. El trabajador guarda avances cada diez ofertas y al completar cada página. No se muestra un porcentaje inventado si el total es desconocido. La consulta de progreso (`/admin/progreso`) requiere sesión, no se almacena en caché y solo lee la base local; no consulta las tiendas. Se pausa cuando la pestaña está oculta, reintenta errores de conexión y avisa si termina la sesión.

## Alcance de los conectores

- Shopify: catálogo público `/products.json`, paginado de 100 publicaciones, una oferta por variante. La moneda se configura manualmente en la tienda: debe coincidir con la real. Este endpoint no está habilitado en todas las tiendas.
- WooCommerce: Store API pública, precios según moneda y unidad menor, disponibilidad y descripciones. Los productos variables se omiten y se reportan: necesitan adaptar el conector antes de importarlos, para no mezclar precios mínimos de un padre con variantes.
- Bsale: conector público para la plantilla que incluye `coll_data_base` en `/collection/vinilos` y `/collection/cds`, probado con Plaza Música. Recorre cada colección en páginas de 100 y sigue su indicación `rel=next`. Guarda un cursor por colección para reanudar errores. Usa `finalPrice` (precio final de la ficha del catálogo, no precio neto ni el anterior al descuento), `variantId`, `defaultImage`, descripción y `totalStock` con `stockControl=1`. Stock cero, bajo pedido o sin datos no se publica. El inventario se toma de los datos del catálogo; algunas plantillas tienen JSON-LD de disponibilidad inconsistente. La moneda debe configurarse correctamente en la tienda. No requiere claves de la API administrativa Bsale. Otras plantillas, rutas o estructuras necesitan adaptar el conector; no se garantiza compatibilidad universal.
- Plaza Música se registra con `php artisan db:seed --class=PlazaMusicaSeeder`. Sus títulos con patrón `VINILO ARTISTA / ÁLBUM` se normalizan para agruparlos, preservando el título de origen. Los marcadores explícitos de formato y algunas características de edición se quitan del nombre general. Las condiciones no indicadas permanecen sin especificar.
- Los registros Bsale sin identificadores, título o enlace de producto se omiten y se reportan en la extracción como observaciones. Una página que no contiene el catálogo estructurado se considera error, no un catálogo vacío. Así no se publican fichas incompletas ni se retiran ofertas por una respuesta inesperada.
- Primera carga verificada de Plaza Música (25 de noviembre de 2026): 4.589 ofertas guardadas (2.237 vinilos, 2.351 CDs y un formato fuera del catálogo). Se completaron ambas colecciones y se omitió un registro del proveedor sin título ni enlace válido. La importación se reanudó correctamente tras detectar ese caso. Verificación del proyecto: 36 pruebas aprobadas, 201 aserciones. Se contrastó en navegador el precio final de $44.993 y la compra habilitada de una ficha de ejemplo frente a sus datos de catálogo.
- No se ejecutan navegadores ni JavaScript de las tiendas. Las fuentes que requieran eso necesitan un conector adicional.
- Límite de 200 páginas por ejecución, peticiones secuenciales con pausa y registro de fallos.
- Las páginas completadas dejan un punto de reanudación: una nueva ejecución continúa desde la página pendiente. Los cambios de catálogo durante un ciclo pueden requerir el siguiente recorrido para reconciliarse.
- `SCRAPER_TRANSPORT=http` usa el cliente HTTP de Laravel. La instalación local usa `SCRAPER_TRANSPORT=system` (cURL del sistema) porque en la prueba de esta tienda el cliente PHP recibió 429 y cURL pudo acceder. Ambos verifican TLS, validan dominios públicos y no siguen redirecciones. El transporte del sistema requiere `curl.exe` en Windows o `curl` en Linux.
- Un error de consulta NO se interpreta como agotamiento. Después de un recorrido completo y validado, las ofertas ausentes quedan despublicadas sin borrar su último estado de origen; si reaparecen con stock vuelven a mostrarse. Un agotado explícito se despublica inmediatamente. Datos sin verificar por más de siete días tampoco se muestran.
- Se guardan observaciones cuando cambia precio o disponibilidad, sin un gráfico público todavía.

## Clasificación sin IA

Se reconocen CD/vinilo y nuevo/usado mediante reglas del título, etiquetas y categorías. Un título `Artista - Álbum` o con guion largo permite proponer una asociación conservadora. No se adivina el artista a partir del vendedor de Shopify. Sin evidencia suficiente, queda pendiente en Publicaciones.

La clasificación del formato usa el tipo original del producto y la variante antes de las etiquetas, categorías y atributos. Una descripción libre que menciona CDs o vinilos no basta para decidir el formato; un campo explícito `Formato:` sí puede aportar evidencia. Los libros y accesorios se excluyen por tipo/categoría explícitos o datos bibliográficos inequívocos (p. ej. encuadernación de libro, ISBN con número de páginas, o descripción de un volumen de la colección 33 1/3). Un disco que se llama “The Book of Souls”, incluye un booklet o gira a 33 1/3 RPM no se excluye por esas palabras.

Se guarda `source_metadata` con los tipos, etiquetas, categorías y atributos recibidos, además del motivo de formato o exclusión. Los productos excluidos no aparecen en el catálogo ni en mínimos y se conservan en administración con su historial. No se permite publicarlos eligiendo CD manualmente. `php artisan catalog:audit-products` revisa los datos históricos sin volver a consultar las tiendas y solo excluye ante evidencia explícita; no reclasifica a ciegas los registros antiguos que aún no tienen metadatos de origen. Las siguientes importaciones completan esa evidencia.

La pantalla Revisar permite fijar artista, álbum, formato y condición. Dos ofertas con el mismo artista y álbum se agrupan; las correcciones manuales permanecen al importar. No se identifican ediciones exactas. La agrupación automática por texto es inicial: variantes de nombres, sufijos de edición y productos especiales necesitan revisión manual. El precio mínimo excluye agotados, precio cero/desconocido, formato desconocido, ofertas sin álbum, tiendas pausadas y datos de más de siete días. Las monedas distintas se presentan separadas.

Cada publicación pública corresponde a artista + álbum + formato: CD y vinilo tienen tarjetas y enlaces separados (`/album/{id}/cd` y `/album/{id}/vinyl`). Los nombres se normalizan por mayúsculas, tildes, puntuación y algunos marcadores explícitos de formato/edición. No se usa similitud difusa para unir títulos distintos. La condición se muestra por oferta y no divide la publicación general. Las fichas solo cargan ofertas publicables; si se agotan todas, la ficha deja de estar disponible públicamente. “Avisarme”, cuando aparece como control de compra/disponibilidad, también despublica la oferta. No se toma una mención genérica en la descripción como prueba de agotamiento.

## Logos y segunda tienda

Obi Vinilos (WooCommerce, `https://obivinilos.cl`) se registra con `php artisan db:seed --class=ObiStoreSeeder`. La primera importación completa incorporó 2.346 publicaciones el 25 de noviembre de 2026. El conector conserva descripción corta y extensa y reconoce formato/condición a partir de categorías y atributos.

El logo se descubre al importar por primera vez buscando imágenes de marca del HTML, con icono del sitio como alternativa. Se guarda su URL pública, no se descargan ni ejecutan archivos de las tiendas. Se puede editar o extraer de nuevo desde Editar tienda, o ejecutar `php artisan stores:logos`. Si la extracción del logo falla, el catálogo sigue importándose. Las ofertas muestran “Vendido por:” junto al logo y nombre; sin logo se conserva el nombre.

`php artisan catalog:regroup` reagrupa asociaciones automáticas existentes con las reglas actuales y decodifica títulos de origen; conserva las clasificaciones manuales. No borra los álbumes antiguos para preservar su referencia administrativa. Las URLs públicas antiguas sin formato redirigen a un formato con ofertas publicadas.

Las descripciones se muestran como texto escapado; se conservan títulos e imágenes originales. Los vínculos a las tiendas abren en otra pestaña. El envío no forma parte del precio mostrado.

Las descripciones se compactan al importar: una línea por dato o canción, sin líneas vacías repetidas, y una separación breve antes del tracklist o los lados del disco. `php artisan catalog:clean-descriptions` aplica la misma limpieza a lo ya guardado, sin volver a consultar las tiendas.

Musicland (`https://musicland.cl`) utiliza WooCommerce y se registra con `php artisan db:seed --class=MusiclandSeeder`. Comparte el conector público de Obi Vinilos, con logo automático e intervalo inicial de 48 horas. Su catálogo también contiene equipos y productos con categorías de formato contradictorias: se aplican las exclusiones y la revisión conservadora habituales. Las descripciones admiten textos extensos de box sets mediante una columna MEDIUMTEXT; la migración conserva esa capacidad al revertirse para evitar pérdida de tracklists.

La identidad normaliza espacios alrededor de `/`, `&` y `+`, además de mayúsculas, tildes y caracteres invisibles: `AC / DC` y `AC/DC` comparten álbum, sin borrar espacios entre palabras distintas. `catalog:regroup` aplica la regla a asociaciones automáticas existentes y conserva revisiones manuales. Los importadores guardan SKU y códigos de barras disponibles; también se extraen números de catálogo explícitos de la descripción. Un GTIN solo se considera válido con longitud estándar y dígito de control correcto y se representa con 14 dígitos (UPC y EAN con cero inicial equivalentes). Los códigos originales se conservan en administración como evidencia adicional; no se fusionan títulos contradictorios ni se usa similitud de SKU como prueba automática. El formato público sigue separado entre CD y vinilo.

Billboard (`https://www.billboard.cl`) se registra con `php artisan db:seed --class=BillboardSeeder`. Usa Bsale con colecciones `vinilos` y `cd`, configuradas por dominio en `config/scraping.php`. El conector admite tanto el bloque JSON `coll_data_base` como el objeto JSON contenido en `window.INIT.collections.push(...)`; solo decodifica el literal JSON y nunca ejecuta JavaScript. Los títulos sin separación fiable de artista y álbum quedan pendientes; no se adivinan sus límites a partir de nombres concatenados.

La identificación de Billboard también contrasta prefijos completos de artista y álbum con referencias de otras tiendas, admite nombres invertidos marcados con coma (`MORISSETTE,ALANIS`) y variantes inequívocas con/sin `The`. Si el álbum completo coincide se reutiliza su identidad; si solo se conoce el artista se exige un límite inequívoco y un nombre de varias palabras o una inversión explícita. Nombres de una palabra sin álbum conocido, colaboradores ambiguos y múltiples candidatos quedan pendientes. No se usa similitud difusa ni IA, ni se aprende de las propias inferencias de Billboard. Se guarda `identity_evidence`, visible al revisar la publicación. Las próximas importaciones usan las mismas reglas. `php artisan catalog:identify-billboard` simula sobre pendientes ya guardados; `--apply` guarda las asociaciones, conserva correcciones manuales y no modifica precio, stock ni fecha de comprobación. `--examples=4000` amplía el informe de ejemplos.

La segunda revisión de Billboard unifica referencias de artista con artículo inicial o final (`The Beatles`, `BEATLES, THE`; `Los Bunkers`, `BUNKERS, LOS`), admite apellidos compuestos con coma y separadores sin espacios. Para artistas de una palabra se exigen dos tiendas y dos álbumes, o al menos tres álbumes y cinco caracteres de nombre; palabras genéricas como `Love`, `Air`, `Yes` o `Heart` siguen requiriendo coincidencia de álbum. `G.H.` se contrasta con `Greatest Hits` únicamente como título completo, y `Various Artists`/`Varios Artistas` permite identificar compilaciones explícitas. No se interpreta `OST` por sí solo como varios artistas, ni se consumen iniciales de compositores como parte del álbum. El informe de `catalog:identify-billboard --examples=4000` incluye tanto asociaciones propuestas como títulos no resueltos. Las referencias de nombres obtenidas por estas reglas no se realimentan al diccionario.

La revisión por códigos se ejecuta de forma explícita con `php artisan catalog:enrich-billboard --apply --limit=300` (por defecto solo pendientes con stock; `--include-out-of-stock` incluye agotados y `--offer=ID` permite comprobar uno). Lee el SKU/GTIN del bloque Product JSON-LD de la ficha, exige código válido y coincidencia de formato, artista y álbum en una respuesta completa de MusicBrainz. Un resultado ambiguo o error no asigna identidad. Hay pausas de al menos 1,1 segundos entre consultas de MusicBrainz, caché privada de siete días y bloqueo para impedir dos revisiones simultáneas; se detiene tras diez errores. Las respuestas con error no se cachean como ausencias. La consulta externa no cambia precio, stock ni fecha de comprobación; una identidad confirmada se conserva en las siguientes importaciones solo mientras el título original sea el mismo. No se añadió esta tarea al programador automático. Se conserva el enlace de MusicBrainz en `verified_identity.source_url`. Documentación y condiciones del servicio: https://musicbrainz.org/doc/MusicBrainz_API .

También se distinguen prefijos de artista solapados (p. ej. Pink/Pink Floyd) cuando el nombre más específico tiene al menos dos tiendas y tres álbumes de referencia y las demás coincidencias son prefijos estrictos. Se limpian separadores literales `\\t`/`\\n`, errores explícitos de prefijo `VNILO`/`VIN ILO` y notas técnicas de edición solo al contrastar títulos completos; se conservan subtítulos musicales como `(Live in New York)`.

La Tienda Nacional (`https://latiendanacional.cl`, Shopify) se registra con `php artisan db:seed --class=LaTiendaNacionalSeeder`. Por su catálogo mixto se recorren únicamente las colecciones públicas `vinilos` y `cds`, definidas en `scraping.shopify_collections` por dominio. El campo `shopify_collection` guarda la colección pendiente junto con `next_page`; un fallo no se interpreta como agotamiento y solo un recorrido completo concilia ofertas ausentes. El título original se conserva, pero se elimina el sufijo explícito `| VINILO` o `| CD` para agrupar álbumes y se retira `(PREVENTA)` del nombre del artista sin publicar esa oferta como disponible. Se conservan las exclusiones de libros y accesorios y el stock por variante.

Punto Musical (`https://puntomusical.cl`) se registra con `php artisan db:seed --class=PuntoMusicalSeeder`. Su catálogo público usa la ruta anterior `/wp-json/wc/store/products`, configurada por dominio en `scraping.woocommerce_endpoints`; los demás sitios WooCommerce conservan `/wp-json/wc/store/v1/products`. Se reutilizan las reglas de paginación, moneda, variantes, stock, clasificación y exclusiones del conector común. Los sufijos de formato con guion (`Álbum – VINILO`) se eliminan junto con el guion al normalizar el nombre del álbum. El transporte cURL del sistema reintenta errores transitorios de conexión (18, 28, 35, 52, 55 y 56) dentro de su máximo de tres intentos, con pausas de 5 y 10 segundos. Las consultas configuradas sin reintento, como MusicBrainz, mantienen un solo intento.

`php artisan catalog:review-punto` simula la reclasificación de pendientes de Punto Musical; `--apply` la guarda. Usa los metadatos ya importados y no hace consultas externas. Reconoce cantidades de varios dígitos (`10CD`, `56CD`), toma como formato principal el sufijo explícito del título en esta tienda y diferencia a la artista LP del formato. Los DVD/Blu-ray/cassettes identificados y los equipos de reproducción se excluyen; un CD con DVD adicional se conserva como CD. También contrasta GTIN válidos y únicos con otras tiendas, exige nombre compatible y deja pendientes códigos contradictorios. Para artista/álbum puede usar referencias de otras fuentes o separadores explícitos, sin aprender de las propias asociaciones de Punto Musical. Bandas sonoras sin artista claro y compositores unidos no se separan a ciegas. Se guardan las evidencias en los metadatos y se conservan stock, precio, fecha de comprobación y revisiones manuales. Las siguientes extracciones de Punto Musical aplican la misma revisión automáticamente.

Al Toque Records (`https://altoquerecords.cl`, Shopify) se registra con `php artisan db:seed --class=AlToqueRecordsSeeder`. Se importa mediante el catálogo público común, con precio y stock por variante. Los tipos `Vinilo usado` y `Nuevos & Reediciones` aportan la condición. Se conservan título y descripción originales, pero las notas explícitas de edición (`LIMITED EDITION`), segunda mano (`2DA MANO`), postal incluida y colores técnicos (`MARBLE`, `SPLATTER`, `SWIRLS`) se omiten de la identidad del álbum; la condición sigue mostrándose por oferta.

`php artisan catalog:review-altoque` simula la revisión de pendientes de Al Toque Records; `--apply` guarda los resultados sin modificar precio, stock, condición, fecha de comprobación ni correcciones manuales. Lee bloques explícitos `Formato:`/`Format:` de las descripciones (incluidos `2 x Vinilo` y un CD adicional), diámetros de discos en el título y separadores con punto o guion. Gift cards de la tienda, slipmats, calendarios y logos digitales quedan excluidos. El SKU original se conserva: solo para esta tienda puede derivarse un código de `N` seguido exclusivamente de dígitos si cumple longitud y checksum GTIN; ese código requiere una coincidencia local única y nombre compatible para aportar identidad o formato. Las referencias excluyen a la propia tienda. Las bandas sonoras no se asignan a un artista por un prefijo parcial del título. Las próximas importaciones usan las mismas reglas; no se añaden consultas a servicios externos.

El empaque explícito al final del nombre (`CD Jewel Case`, `CD Digipak` o `CD Digipack`) se omite de la identidad del álbum. Por ejemplo, `Adele – 30 CD Jewel Case` comparte álbum con `Adele – 30`, manteniendo el título original de la oferta y la separación pública entre CD y vinilo.

## Revisión de portadas sin IA

La administración incorpora `/admin/portadas`, enlazada como **Portadas**. El botón **Comparar portadas** encola un recorrido con filtro opcional de artista y límite de imágenes nuevas **por lote** (25 por defecto en el formulario). Con artista vacío recorre todo el catálogo identificado de tiendas activas, incluidos agotados. También puede ejecutarse `php artisan covers:scan --limit=25` o filtrarse con `--artist=Adele`; siempre se encola, y `--queue` se conserva por compatibilidad. Se necesita PHP GD y el trabajador activo. No se usan modelos, embeddings ni APIs de IA.

Los pares y las imágenes pendientes se guardan en MySQL. Cada trabajo descarga hasta el límite por lote, con una pausa de medio segundo entre imágenes nuevas y un presupuesto aproximado de 90 segundos; una consulta ya iniciada puede excederlo. Procesa hasta 500 imágenes cacheadas y 1.000 pares preparados por trabajo, y encola automáticamente el siguiente hasta resolver el recorrido. No hay límite global de pares ni de dos portadas por álbum: se consideran todas sus URLs distintas. El progreso muestra imágenes, pares resueltos, lotes, propuestas y errores acumulados. El cursor de lote evita repetir trabajos atrasados; las descargas y pares ya guardados se reutilizan tras un reintento. `covers:continue`, programado cada minuto, recupera continuaciones perdidas con más de diez minutos sin avance cuando no existe ya un trabajo del recorrido en la cola. Se requieren trabajador y programador activos (`iniciar-local.ps1`); no inicia otro recorrido completo periódicamente. Cada recorrido toma una instantánea del catálogo; para incluir nuevas importaciones posteriores se inicia otro desde el administrador al terminar el actual.

El arranque local configura el trabajador con `--memory=512`, porque preparar el plan completo de unas 48.000 ofertas supera el umbral predeterminado de 128 MB que haría salir al trabajador después del primer lote. La cola y los puntos de avance permanecen en MySQL si se apaga el equipo; al reiniciarlo se ejecuta nuevamente `iniciar-local.ps1`.

La huella `phash-dct32-v1` convierte la imagen a luminancia de 32 × 32, aplica una DCT y compara los 63 coeficientes AC de baja frecuencia con su mediana; se almacena como 16 dígitos hexadecimales, con el bit DC fijo. Se proponen distancias de Hamming de hasta 10 y similitud textual mínima de 0,30: son umbrales iniciales para revisión humana, no probabilidades. Solo se comparan ofertas del mismo artista normalizado y formato CD/vinilo, en álbumes distintos, con identidad conocida e imagen. Se excluyen artistas genéricos de compilaciones, imágenes uniformes o URLs de imágenes genéricas conocidas. Números de álbum contradictorios como 25/30 bloquean la propuesta. No se afirma que este filtro encuentre todas las variantes de portada, fotos o recortes. Las imágenes fallidas se contabilizan y sus pares se omiten sin bloquear las demás comparaciones.

Para detectar variantes como «Awake», «Awake [1994] Ed. EUR» o «AWAKE (LTD. EDITION)», la comparación omite etiquetas explícitas de edición y color del soporte; también reconoce prefijos de formato en el artista, como «Vinilo Dream Theater». Estas equivalencias solo generan propuestas: no reescriben el catálogo ni agrupan automáticamente. Se mantienen separados CD/vinilo y números de títulos reales. Las huellas válidas se reutilizan siete días; las descargas fallidas se reintentan en un nuevo recorrido después de una hora. Un recorrido dirigido a un artista puede encolarse aunque exista uno general activo, sin reemplazar su plan guardado. Por ejemplo: `php artisan covers:scan --artist="Dream Theater" --limit=100`. Los planes ya preparados no incorporan las nuevas reglas de selección de pares: hace falta iniciar una comparación nueva.

Las imágenes se descargan con límite de 5 MB y 16 MP, solo JPEG/PNG/WebP. Las miniaturas JPEG quedan en almacenamiento privado y se sirven con autenticación. Las redirecciones de imágenes se siguen hasta tres saltos, validando destinos públicos y fijando DNS en cada uno; las consultas de catálogo continúan sin seguir redirecciones. Las huellas, propuestas y recorridos se guardan en sus tablas dedicadas.

Toda agrupación requiere elegir el álbum de destino y confirmar que es el mismo álbum y formato. Se mueven solo ofertas automáticas del formato elegido y se marcan revisadas para conservar la decisión al importar; no cambian títulos originales, condición, stock, precio ni fecha de comprobación. Las clasificaciones manuales previas se protegen. Se registran las ofertas movidas y se permite deshacer mientras no haya cambios posteriores. Descartar evita volver a proponer el mismo par con las mismas imágenes e identidades; propuestas con datos cambiados no se pueden aprobar. El primer recorrido real dejó pendiente Adele «25 CAN»/«25», con distancia 6; no se agrupó automáticamente.

## Estadísticas del catálogo

La sección privada `/admin/estadisticas` ofrece resumen general y por tienda, incorporaciones, agotamientos confirmados, reposiciones y cambios de precio. Filtra por fechas inclusivas en America/Santiago, tienda, formato y movimiento; el CSV UTF-8 con BOM y separador punto y coma exporta todos los registros filtrados, no solo la página. Neutraliza fórmulas en las celdas. Los contadores resumen los cuatro movimientos con los mismos filtros de fechas, tienda, formato y carga inicial; el filtro de tipo se aplica al listado y a la exportación.

`offer_events` se registra en la misma transacción que cada oferta y observación. Solo `in_stock → out_of_stock` cuenta como agotamiento y `out_of_stock → in_stock` como reposición; no se interpretan ausencias, fallos, preventas ni estados desconocidos como ventas o reposiciones. Se guarda la comprobación anterior y la fecha de detección. Las novedades son ofertas por tienda, no álbumes únicos. La primera carga de cada fuente se marca y se oculta por defecto. No se suman importes ni se infieren unidades vendidas. El formato y la identidad del disco usan la clasificación actual, de modo que una corrección manual también se refleja en los filtros.

Después de migrar, `php artisan stats:backfill` recupera eventos del historial existente por lotes de 200 ofertas. Se puede repetir: las claves de evento evitan duplicados y conservan los registros nuevos ya existentes. La carga inicial histórica se determina usando la primera extracción completada de cada tienda; sin una extracción completada se considera carga inicial. Las observaciones antiguas no registraban moneda ni todas las comprobaciones sin cambios: sus variaciones numéricas se muestran con moneda no registrada y su referencia anterior es la observación anterior disponible. Desde esta implementación se guardan moneda y comprobación anterior; un cambio de moneda o de precio desconocido no se cuenta como variación de precio. El historial recuperado se distingue del nuevo.

## Rankings de tiendas

Cada tienda permite elegir **Identificar automáticamente si es nuevo o usado**, **Todos los productos son nuevos** o **Todos los productos son usados**. Se conserva el campo `default_condition` (`unknown`, `new`, `used`), pero las opciones `new`/`used` ahora son políticas obligatorias, no simples valores de respaldo. Al guardar se actualiza la condición de las ofertas existentes, incluso las revisadas, sin cambiar identidad, formato, precio, stock o comprobación. Las siguientes extracciones aplican esa política aunque la fuente diga otra cosa; el importador consulta y bloquea la configuración vigente por producto para evitar que un trabajo iniciado antes use una política antigua. La lista de tiendas muestra el modo elegido y la edición individual remite a esa configuración si la condición está fijada.

Al volver a automático se reevalúan los metadatos guardados y el título de las ofertas no revisadas, respetando correcciones manuales y conservando «sin especificar» cuando no hay evidencia. Un cambio de condición invalida los rankings y cierra las rebajas cuyo seguimiento correspondía a la condición anterior; no genera bajadas de precio ni comprobaciones ficticias. Punto Musical se configura como «Todos los productos son nuevos» por confirmación del usuario.

La revisión de fuentes oficiales del 26/11/2026 queda en `.local/store-condition-review.json`, con enlaces, motivos, modos y cantidades por tienda. Se aplicó «Todos nuevos» a Tienda Vinilos y La Tienda de Música por declaración expresa en sus páginas; las mixtas o no confirmadas conservan modo automático. La identificación automática descarta expresiones musicales como New Wave, New Age, Nueva Canción, Nueva Ola o The Used como evidencia de condición y reconoce afirmaciones explícitas en descripciones, como «nuevo y sellado», «Estado: Nuevo» o «Vinilo usado». Se conservan clasificaciones anteriores sin metadatos en revisiones de registros antiguos cuando no existe evidencia nueva ni contradictoria. Las categorías antiguas de Viniloteca se recuperaron de su API pública; los registros antiguos de Obi se restauraron verificando sus huellas de identidad del seguimiento y los totales previos, documentado en `.local/obi-condition-recovery.json` y `.local/viniloteca-condition-recovery.json`. El script de revisión guarda copias individuales de las condiciones antes de aplicar nuevas revisiones.

Los rankings están en `/rankings` (público) y `/admin/rankings` (autenticado). Filtran por CD/vinilo, nuevo/usado y CLP/USD/EUR, sin convertir monedas. Solo consideran ofertas identificadas, de tiendas activas, no excluidas, disponibles, no ausentes, con precio positivo y comprobadas en las últimas 72 horas. El caché dura cinco minutos y cambia de versión después de confirmar transacciones que modifican precio, identidad o disponibilidad, y al terminar una importación.

El ranking de precios separa nuevos y usados y excluye condición desconocida. Elige el precio mínimo por tienda, álbum, formato y condición, exige al menos dos tiendas por grupo y 30 álbumes/formato comparables por tienda. El índice es 100 por la mediana de las relaciones entre precio de la tienda y mediana de sus competidores; menor es mejor. Muestra cantidad comparada y porcentaje de mínimos, incluidos empates. Las tiendas sin muestra suficiente no reciben posición. Cada fila indica cuántos competidores distintos tiene. Se advierte muestra concentrada cuando más del 50% de sus discos se compara exclusivamente con el mismo competidor; la presencia de un competidor en comparaciones con varias tiendas no activa por sí sola el aviso. Las ediciones pueden variar y las muestras compartidas difieren, como advierte la página.

La variedad cuenta álbum y formato una sola vez aunque haya múltiples ediciones o condiciones; muestra además CDs, vinilos y publicaciones. Respeta todos los filtros, incluida moneda. Los descuentos ordenan por mediana de porcentajes de ofertas históricas activas; requieren diez álbumes/formato distintos en oferta y muestran su proporción del catálogo. Por álbum/formato/condición se considera la publicación más económica y, si hay rebajas en más de una condición, ese álbum/formato cuenta una vez con su mayor porcentaje.

`offer_price_days` guarda las comprobaciones diarias, incluso sin cambios, con mínimo intradía y precio más reciente. `offer_price_tracking` conserva el estado de la rebaja. Una oferta verificada requiere mejorar el mínimo de los 30 días previos a su inicio, al menos diez días con comprobaciones y cobertura desde el comienzo de la ventana sin intervalos mayores de 72 horas. La última comprobación anterior al inicio de la ventana aporta una referencia conservadora y no puede superar las 72 horas de antigüedad. Las jornadas inválidas, cambios de moneda/identidad y huecos de seguimiento impiden verificar la oferta. La referencia se mantiene fija durante la rebaja; una subida, indisponibilidad, cambio de identidad o hueco de seguimiento la cierra. La web deja de mostrarla si ya no coincide con precio, identidad o comprobación actual. Una nueva bajada se contrasta nuevamente con el mínimo histórico, incluyendo los precios bajos de ofertas anteriores.

Sin cobertura histórica suficiente se muestra **Bajada detectada** con ahorro, porcentaje y fechas, tanto en el ranking como en la ficha de álbum. Estas bajadas no suman al ranking de descuentos verificados. `php artisan prices:seed` inicia, de forma repetible, el seguimiento con la última comprobación conocida de las ofertas disponibles recientes; no reconstruye días de historial ni inventa promociones. Las siguientes extracciones completan el historial automáticamente; hay que reiniciar el trabajador al desplegar este cambio.

## Comprobaciones

`php artisan rankings:audit` verifica las 27 combinaciones de formato, condición y moneda en una instantánea consistente de MariaDB y con la hora de corte fijada. Contrasta agrupaciones y precios mínimos mediante SQL independiente, medianas de competidores, muestras, empates de precio mínimo, orden de las tiendas, variedad y descuentos. Renderiza las vistas pública y administrativa y comprueba que sus posiciones coincidan y que las tiendas no clasificadas queden sin posición. Guarda resultados y cobertura por tienda en `.local/rankings-audit.json`; no modifica productos, precios ni stock. Los estados que aún no tienen ejemplos reales se cubren además con `RankingsTest`.

`php artisan stats:audit` contrasta todas las tiendas, formatos, tipos de movimiento, inclusión de carga inicial y límites de fechas con consultas SQL independientes sobre una instantánea consistente de MariaDB. Comprueba los totales generales, el desglose por tienda, la paginación, el CSV completo, UTF-8, columnas, valores filtrados y protección contra fórmulas; también contrasta las transiciones del historial con sus eventos. No modifica ofertas, precios, stock ni eventos. Guarda el informe en `.local/statistics-audit.json` y un CSV general de referencia en `.local/estadisticas-todas-las-tiendas.csv`, fuera de la carpeta pública. Las extracciones pueden continuar mientras se ejecuta.

```powershell
cd app
php artisan test
php artisan view:cache
```

Las pruebas usan SQLite en memoria, no alteran la base real. Cubren agrupación, importaciones repetidas, agotados, fallos, correcciones persistentes, colas duplicadas, moneda WooCommerce y acceso administrativo.

Verificación inicial del 25 de noviembre de 2026: 12 pruebas aprobadas (56 aserciones), migraciones aplicadas en MariaDB de XAMPP e importación completa de Vinilos Por Mayor. Se importaron 1.176 ofertas: 879 vinilos, 276 CDs y 21 formatos sin especificar. Había 72 publicaciones pendientes de artista/álbum o formato. Se verificaron en navegador el catálogo, la búsqueda, una ficha de álbum y la pantalla inicial de administración. No se creó una cuenta administrativa: el usuario elige sus propias credenciales en la primera visita.

## Preparar producción

Configura un servidor con directorio público `app/public`, PHP compatible, base de datos y usuario propios, `.env` de producción, `APP_DEBUG=false`, HTTPS, respaldos, cron y supervisión de trabajadores. Ejecuta migraciones y cachea configuración/vistas. Conserva las credenciales fuera del repositorio. La creación inicial de administradores por web está restringida al entorno local.
# Condición por categoría

El selector **Cuando no coincida ninguna categoría** permite elegir Sin especificar, Nuevo o Usado. Solo actúa cuando se recibieron categorías válidas y ninguna coincide; la falta de categorías y las coincidencias contradictorias siempre quedan sin especificar. Por ejemplo, Disquería: categoría de nuevos `Nuevos y Sellados`, categorías de usados vacías y selector `Usado`. Esta regla aplica también al catálogo existente al guardar y respeta las correcciones manuales.

En Administrador → Editar tienda, selecciona **Identificar condición por categoría** y escribe las categorías de nuevos y usados en sus campos separados, una por línea. Puedes usar el nombre o slug exacto; se normalizan tildes, mayúsculas, espacios y guiones. No se usan coincidencias parciales ni se heredan subcategorías.

Al guardar se reclasifican las ofertas existentes no corregidas manualmente y se invalidan los rankings. Las próximas extracciones usan las reglas vigentes. Por defecto, si no hay coincidencia la condición queda sin especificar; el selector permite definir otra condición para esos casos. Si el producto coincide con ambos grupos, siempre queda sin especificar. No se modifican precios, stock ni fechas de comprobación. Se impide guardar una categoría en ambos grupos.

WooCommerce conserva nombres y slugs de categorías en `source_metadata`; las importaciones antiguas pueden necesitar una nueva extracción para obtener los slugs. Bsale permite comparar la colección consultada. Shopify no entrega las colecciones en su catálogo público: requiere un conector adicional para usar este modo. Las etiquetas y los tipos de producto no se toman como categorías. Los campos quedan almacenados por tienda para futuros filtros.

# Identificación de Needle sin IA

El conector de Needle conserva el campo público Shopify `vendor`, que esta tienda usa para indicar el artista. La adaptación lee ese artista y el título del álbum, retira el artista al final de títulos `Álbum – Artista` y normaliza los indicadores de formato. Una coincidencia completa de artista, álbum y formato reutiliza la publicación general de otra tienda. No se usan similitudes aproximadas ni se agrupan CDs con vinilos. Los títulos antiguos sin artista comprobable quedan pendientes. Las correcciones manuales se conservan y los equipos de reproducción quedan excluidos.

Para revisar el catálogo existente se puede ejecutar `php artisan needle:review --catalog=../.local/needle-live-catalogue.json` y añadir `--apply` para aplicar la propuesta. El archivo de entrada contiene `complete=true` y los productos de todas las páginas públicas. La revisión crea un respaldo y un informe en `.local`, conserva precio, condición, stock y fecha de comprobación y cierra el seguimiento de descuentos cuya identidad cambió. Las próximas extracciones aplican automáticamente la adaptación.

# Precios inválidos del origen

La importación comprueba que los precios sean finitos, no negativos y representables en las columnas DECIMAL(14,2), antes de guardar ofertas e históricos. Un valor fuera de rango queda como precio nulo, despublicado y con el valor recibido en `source_metadata.price_issue`. La extracción continúa y termina con una observación que indica cuántos precios fueron rechazados. La siguiente extracción puede recuperar automáticamente el precio si la tienda lo corrige; no se adivina un precio ni se conserva uno anterior como vigente.

# Discos incluidos en la muestra del ranking

El contador de álbumes comparados enlaza a `/rankings/{tienda}/comparados/{new|used}` (también en `/admin/rankings`). Conserva formato, condición y moneda. La página usa los mismos filtros de disponibilidad y antigüedad que el cálculo del ranking, muestra doce álbumes por página y las tres ofertas más económicas de tiendas distintas, o dos si solo existen dos. Los precios empatados reciben las mismas estrellas. El precio de la tienda consultada permanece visible aunque quede fuera de las tres más baratas. Cada álbum enlaza a todas sus alternativas y descripciones.

# Tiendas recomendadas: mínimo de 100 productos

`/rankings` y `/admin/rankings` muestran hasta diez tiendas con al menos 100 productos comparables, ordenadas por el precio relativo exacto. Se usa toda la muestra disponible, sin limitarla a cien. En la vista general se calcula la mediana del conjunto de relaciones de nuevos y usados, comparados siempre por separado; no se promedian los índices de ambas condiciones. Los filtros de formato, condición y moneda también se aplican a esa muestra.

Las estrellas representan la posición en el Top 10: 5 en el primer puesto y 3 en el décimo, con una progresión lineal redondeada a un decimal. Si hay menos tiendas, se mantiene esa misma escala por posición. El tooltip conserva la diferencia real de precios respecto de la referencia. No son reseñas ni calificaciones de servicio. Las tiendas restantes aparecen sin estrellas; las que no alcanzan el mínimo tampoco reciben posición. El contador «Productos recomendados» abre la muestra completa, con sus ofertas y filtros. Las estadísticas de variedad, descuentos y bajadas se encuentran en `/rankings/estadisticas` y su equivalente privado.

Auditoría independiente de Obi: `.local/audit-obi-comparisons.php`; comprueba las 27 combinaciones de formato, condición y moneda, las tres ofertas mínimas por tiendas distintas, empates y correspondencia entre muestra y ranking. Guarda resultados en `.local/obi-comparisons-audit.json`.

# Extracción de agotados de WooCommerce

Las consultas al catálogo público solicitan explícitamente `stock_status[]=instock`, `outofstock` y `onbackorder`. Algunas tiendas, como Viniloteca, ocultan los agotados cuando no se indica este filtro. Incluirlos permite conservar el estado real y registrar las transiciones confirmadas de reposición y agotamiento. Una ausencia del listado por sí sola sigue sin considerarse una venta ni prueba de agotamiento. La fecha del movimiento corresponde a su detección, no a una fecha de venta confirmada.

# Verificación de stock y eventos por tienda

La auditoría `.local/audit-store-stock-visibility.php` contrasta muestras públicas de las tiendas activas y conserva los resultados en `.local/stock-visibility-{id}.json`. En WooCommerce se contrastan un agotado explícito y su visibilidad con y sin el filtro de estados; Shopify se revisa por variante; Bsale usa stock controlado y cantidad real informados por su catálogo.

Después de completar una extracción se verifican hasta 20 publicaciones ausentes por ciclo. La comprobación usa el producto individual de WooCommerce o Shopify, o el JSON-LD de la ficha Bsale, exigiendo que corresponda a la URL del producto y un estado inequívoco. Si el origen no confirma el estado, no se genera un agotamiento confirmado. La regla de desaparición descrita arriba puede generar una posible venta estimada. La comprobación fallida tiene una espera de 24 horas antes de reintentar. Esta revisión no actualiza el precio ni su fecha de comprobación y no vuelve a publicar una oferta ausente. Los eventos de stock quedan fechados cuando se detectan. Una reposición confirmada al reaparecer en el catálogo se registra por el importador común.

`OfferEvents` registra una incorporación por oferta y movimientos de reposición, agotamiento y precio por observación. La carga inicial está registrada y se oculta por defecto en las estadísticas. «Recién agregados» significa primera detección en SoloDiscos, no la fecha original de publicación en la tienda ni la condición nuevo/usado.

# Referencia estadística desde el registro en SoloDiscos

Los movimientos se miden desde que SoloDiscos conoce una oferta. Un agotamiento exige una disponibilidad anterior confirmada `in_stock` y una posterior `out_of_stock`; una reposición exige el paso inverso. Encontrar por primera vez un producto sin stock no crea un agotamiento ni una novedad disponible. Las próximas extracciones omiten productos no disponibles que nunca habían estado registrados y siguen actualizando los conocidos, aunque lleguen a cero.

Las incorporaciones históricas cuya primera observación no tenía stock se conservan como estado de referencia (`initial_load=true`), sin borrar ofertas ni movimientos válidos posteriores. Las estadísticas y el CSV normales excluyen esas incorporaciones. No se reinicia el historial al día actual. «Vendidos» muestra posibles copias calculadas por el seguimiento de cantidades y las reglas de estimación descritas arriba; no se presentan como ventas confirmadas.

# Cantidades y posibles copias vendidas

Cada oferta conserva `stock_quantity`, `stock_quantity_source` y `stock_quantity_checked_at`. Las observaciones guardan la cantidad y su origen. WooCommerce usa cantidades explícitas, `low_stock_remaining` o números inequívocos del texto de disponibilidad; Shopify usa `inventory_quantity` cuando lo expone; Bsale usa `totalStock` con control de stock activo. Sin cantidad informada se usa 1 para disponible, 0 para agotado y nulo para desconocido. La administración distingue cantidades informadas, estimadas, cero confirmado y desapariciones.

Una baja entre cantidades informadas registra su diferencia como `possible_sale`; una última cantidad informada que pasa a agotado confirmado usa cero como final. Si solo había disponibilidad, pasar de 1 a 0 suma una posible copia. Los cambios entre cantidad informada y estimada, sin agotamiento, solo establecen una nueva referencia. Los aumentos y las primeras lecturas no generan posibles ventas. La referencia se inicializa con `php artisan stocks:baseline`, sin crear ventas retroactivas.

Según la regla del proyecto, una publicación anteriormente disponible que desaparece después de un recorrido completo genera tantas posibles copias vendidas como su última cantidad registrada: por ejemplo, 2 → 0 suma 2; si no informaba cantidades, 1 → 0 suma 1. Se registra stock efectivo 0 y origen `catalog_disappearance`; no se vuelve a contar mientras siga ausente, ni al recibir posteriormente la confirmación de stock 0. No se aplica a extracciones fallidas, caídas anormales o recorridos con registros omitidos por incompatibilidad. Si la ficha confirma que continúa disponible, no se estima una venta por ausencia de la colección. Las ofertas ausentes permanecen despublicadas.

El cuadro «Vendidos» suma unidades de estos eventos; el listado, los filtros y el CSV explican el stock anterior y posterior y si la baja procede de cantidades informadas, disponibilidad estimada o desaparición. Son posibles copias vendidas: incluyen hipótesis y ajustes de inventario, no confirmaciones de compra. El seguimiento nuevo no reconstruye cantidades que no se hubieran guardado históricamente.

## Políticas públicas

Las páginas `/politicas/compras`, `/politicas/transparencia`, `/politicas/privacidad`, `/politicas/seguridad` y `/politicas/tiendas` son públicas y están enlazadas en el pie de página. Las fichas y comparaciones incluyen un aviso de compra directa en cada tienda, sin pagos ni pedidos en SoloDiscos. Los textos y su fecha de revisión se mantienen en `app/config/policies.php`; no requieren migraciones ni cambios en `.env`.

Las políticas públicas describen las funciones verificadas del sitio y usan la identidad legal informada de SoloDiscos. Privacidad y cookies se dirige a visitantes del catálogo: navegación, cookies técnicas, almacenamiento de sesión, contadores agregados, recursos externos y consultas. Los datos de cuentas, representantes, firmas e integración se explican en Información para tiendas. El canal público es /contacto, con destino fijo contacto@solodiscos.cl. No se anuncian certificaciones, plazos de respuesta o mecanismos de eliminación automática inexistentes.

Después de actualizar el código en producción, ejecutar desde la carpeta `app`: `php artisan config:clear`, `php artisan route:clear` y `php artisan config:cache`. Esto incorpora el archivo de políticas en servidores que ya tenían la configuración cacheada; se conserva el `.env` del servidor.

## Portal para tiendas

Acceso público en `/tiendas/ingresar` y registro en `/tiendas/registro`, enlazados en el pie de página. Solo admite tiendas activas ya incorporadas al catálogo y correo del dominio exacto de su URL (sin `www`). No acepta subdominios diferentes, dominios parecidos ni correos personales. Cada persona del dominio puede registrar su propia cuenta. Los enlaces de verificación caducan en 60 minutos y requieren ingresar con la cuenta destinataria. No hay acceso al panel hasta verificar. Si se desactiva la tienda o cambia su dominio, sus cuentas dejan de acceder. No se reutiliza la tabla de administradores: el guard `store` y la tabla `store_accounts` son independientes de `web` y `users`.

El portal incluye resumen, catálogo paginado con filtros y estados, comparación de precios, estadísticas por fecha y formato, recuperación de contraseña y solicitudes de corrección. Las consultas se limitan al `store_id` de la cuenta autenticada e ignoran parámetros de tienda enviados por el cliente. Las comparaciones se realizan por álbum, formato y condición, con stock y comprobación dentro de las últimas 72 horas; usan el mínimo por tienda y reconocen empates. Las estadísticas reutilizan el registro existente y distinguen posibles copias vendidas de ventas confirmadas. La medición de consultas y clics se describe más abajo; no atribuye compras.

En `/admin/solicitudes-tiendas` el administrador revisa las solicitudes, abre la publicación para corregirla si procede y guarda una respuesta como «Resuelta» o «Rechazada». Cerrar una solicitud no modifica el catálogo: las correcciones se guardan primero desde el editor existente. Precio y stock continúan procediendo de las extracciones. La tienda ve el estado y la respuesta; no puede aprobar solicitudes ni editar publicaciones de otras tiendas.

El administrador configura el envío en `/admin/correo` (enlace «Correo SMTP»). Host, puerto, usuario, contraseña, remitente y seguridad se almacenan en `smtp_settings`, sin reemplazar `.env`. La contraseña se cifra con `APP_KEY`, nunca se devuelve en el formulario ni se conserva como dato anterior de validación. No regenerar la clave en producción. Se exige TLS: STARTTLS suele utilizar 587 y TLS directo 465, según el proveedor. Guardar, habilitar y enviar una prueba antes de invitar a tiendas; el remitente debe estar autorizado por el proveedor. Verificación y recuperación se envían directamente por SMTP, sin depender del trabajador de la cola. La aceptación del envío por SMTP no garantiza recepción; comprobar también spam, SPF y DKIM. No se realizaron envíos reales sin credenciales.

Despliegue: subir todos los archivos del cambio, conservar el `.env` y ejecutar desde `app`, en este orden:

```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate --force
php artisan config:cache
```

La migración `2026_11_27_120000_create_store_portal` agrega cuatro tablas y no modifica el catálogo ni las cuentas administrativas. Hasta habilitar SMTP, el registro queda cerrado. Para comprobar aislamiento, dominios, firmas, caducidad, cifrado SMTP, recuperación, precios y solicitudes: `php artisan test --filter=StorePortalTest`.

## Interés, clics y oportunidades

Las estadísticas del administrador (`/admin/estadisticas`) y de cada tienda (`/tiendas/estadisticas`) incluyen consultas, clics, gráfico diario, productos más consultados y con más clics, poca disponibilidad y reposiciones. El administrador puede seleccionar tienda; una cuenta del portal solo consulta sus contadores. El resumen general de consultas cuenta fichas de álbum y formato, sin multiplicarlo por sus vendedores. Para una tienda se muestran consultas de fichas donde se incluyó al menos una de sus publicaciones: no son visitas al sitio del vendedor ni impresiones comprobadas en pantalla. Las consultas por tienda pueden solaparse y no se suman para calcular el total general.

La migración `2026_11_27_150000_create_engagement_statistics` agrega `engagement_state` (fecha de inicio) y `engagement_days` (contadores diarios). No importa tráfico anterior ni modifica el catálogo. Ejecutar después de subir todos los archivos: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan migrate --force` y `php artisan config:cache`. No requiere reemplazar `.env`, servicios externos, IA ni un trabajador de cola.

Las fichas públicas registran consultas; los botones públicos «Ver tienda» de fichas, comparaciones y descuentos utilizan `/ir/{offer}`. Esta ruta solo redirige a la URL almacenada del producto y al dominio de la tienda, con HTTP/HTTPS, y no acepta destinos arbitrarios en parámetros. Los accesos internos del portal y administrador conservan sus enlaces directos. Clic no significa compra ni venta atribuida.

Se excluyen bots conocidos, prefetch y sesiones de administración o tiendas. Se deduplican consultas del mismo álbum/formato durante 30 minutos y clics de la misma publicación durante 60 segundos por sesión, con un límite adicional de solicitudes. No se prometen personas únicas ni eliminación de todos los bots. Los contadores no contienen IP, agente de navegador, sesión ni identificadores de visitante. La caché utiliza hashes con clave de corta duración para deduplicación y protección. La captura falla sin interrumpir la ficha o redirección si hay un problema de almacenamiento; los paneles requieren la migración aplicada. Para probar actividad pública hay que usar una sesión sin ingreso al portal o administrador.

«Poca disponibilidad» significa presencia en una o dos tiendas activas monitoreadas, agrupando álbum/formato/condición y contando tiendas distintas, no publicaciones ni unidades estimadas. Solo usa publicaciones válidas en CLP con stock y comprobación en las últimas 72 horas. No representa el stock nacional. En el portal se limita a discos que la tienda tiene registrados. La lista muestra hasta 15 resultados.

«Oportunidades de reposición» exige un agotamiento explícito reciente en la tienda, que no conserve otra publicación disponible del mismo álbum/formato/condición, que haya stock en otra tienda y que existan consultas generales del álbum/formato o posibles copias vendidas en el periodo. Las señales generales son agregadas: no se muestran clics privados de competidores. Los filtros de fecha/formato afectan a tráfico y señales de demanda; la disponibilidad es una fotografía actual. El filtro de movimiento sigue aplicándose al listado de movimientos y al CSV existente. Los paneles muestran hasta 10 discos consultados, 15 productos con clics y 15 oportunidades, con sus cifras de periodo.

## Descuentos desde el primer precio registrado

El menú público enlaza `/descuentos`, con filtros por tienda, formato, condición, artista/álbum y orden por porcentaje, precio o última comprobación. Se muestran todas las publicaciones que cumplen las reglas, paginadas de 12 en 12. Cada publicación se compara con su propio primer precio positivo identificado en CLP: `(precio inicial - precio actual) / precio inicial × 100`. La fecha de referencia se muestra. Los registros antiguos sin moneda identificada y los de otras monedas no se utilizan ni convierten.

Solo aparecen publicaciones válidas de tiendas activas, con stock, comprobadas en las últimas 72 horas y con precio actual inferior al inicial. Cuando el precio vuelve al inicial o lo supera, dejan de aparecer. Una subida intermedia que todavía deje el precio por debajo del inicial conserva la bajada respecto al inicio. Esta comparación no usa precios tachados del vendedor ni demuestra una promoción oficial. La regla existente de bajadas verificadas con referencia de 30 días conserva su cálculo independiente.

Las tarjetas muestran portada, vendedor, porcentaje, importe, primer precio y gráfico. `/descuentos/{offer}` ofrece el historial completo paginado de 50 registros válidos por página. El gráfico comprime repeticiones y resume hasta 200 puntos conservando extremos; la tabla mantiene los registros originales. La línea une observaciones, no prueba el precio entre comprobaciones. Las fichas muestran el porcentaje por tienda y el catálogo destaca la bajada de su oferta más barata en CLP cuando corresponde.

La migración `2026_11_27_170000_index_offer_price_history` agrega únicamente un índice a `offer_observations`; no crea tablas ni modifica precios o historial. Tras subir los archivos, ejecutar desde `app`: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan migrate --force`, `php artisan config:cache`. Conservar el `.env` del servidor. Validación: `php artisan test --filter=DiscountsTest`.

### Portadas y detalle de clics en estadísticas

Los listados de interés, clics, poca disponibilidad y reposiciones incorporan miniaturas. Al pulsarlas se abre un modal con portada y clics mensuales de los últimos seis meses calendario, incluido el actual. El detalle mantiene el formato y el ámbito de tienda/publicación de la fila; no hereda las fechas del listado. Los meses anteriores al inicio de la medición se identifican como «Sin medición». La información se consulta al abrir el modal, sin precargar cientos de series.

Los endpoints `/admin/estadisticas/discos/{album}/{format}` y `/tiendas/estadisticas/discos/{album}/{format}` requieren sus respectivas sesiones. El portal fuerza la tienda de la cuenta y rechaza publicaciones ajenas aunque se alteren los parámetros. Las respuestas no se cachean. No hay nuevas tablas ni migraciones. Los movimientos de stock/precio, cuadros de movimientos, resumen por tienda y CSV permanecen exclusivamente en el administrador; el portal de tiendas muestra interés y oportunidades.

### Paginación de revisión de portadas

La revisión admite 100, 200, 300, 400 o 500 propuestas por página, con 100 por defecto. La aprobación individual se realiza con el botón, sin casilla adicional. La aprobación de página admite hasta 500 propuestas del token cifrado emitido para esa página y conserva la cantidad seleccionada al regresar. Siguen vigentes las comprobaciones de artista, formato, datos actuales, correcciones manuales y pertenencia a la página; no se aprueban propuestas mediante solicitudes GET. Se cargan solo los campos necesarios de las ofertas para limitar memoria con páginas grandes.

## SEO técnico y estrategia de posicionamiento

La primera etapa incorpora títulos y descripciones por página, enlaces canónicos en fichas y listados principales, Open Graph/Twitter y JSON-LD de Organization, WebSite, MusicAlbum y BreadcrumbList. No publica valoraciones ficticias, estrellas de reseñas ni ofertas de una edición concreta cuando las tiendas se agrupan por álbum/formato. El marcado de álbum describe el contenido, sin prometer resultados enriquecidos de productos.

Las búsquedas internas, filtros combinados, ordenaciones y tamaños de página alternativos llevan `noindex, follow`. Las fichas con solo parámetros de retorno/campaña conservan su canónico limpio. Las páginas consecutivas del catálogo principal mantienen canónicos propios; no apuntan todas a la primera. Las zonas privadas y redirecciones externas incorporan `X-Robots-Tag: noindex, nofollow`; la autenticación sigue siendo el control de acceso. `robots.txt` restringe el rastreo de administración, portal y redirecciones y anuncia el sitemap público.

`/sitemap.xml` enlaza `/sitemap-paginas.xml` y fragmentos `/sitemap-discos-{numero}.xml`, de hasta 1.000 álbumes/formato publicados por fragmento. Agrupa varias ofertas del mismo álbum/formato. La actualización de URL descriptivas documentada al final conserva las fichas sin ofertas vigentes; los excluidos, las tiendas inactivas y las ofertas ocultas por cuota siguen fuera del respaldo público. Se utiliza el catálogo real, sin cargar todos los modelos en memoria, ni inventar fechas de modificación. Las páginas principales sin catálogo disponible no se anuncian en el sitemap. El conteo de fragmentos se guarda por cinco minutos.

Los GET públicos en producción redirigen permanentemente al host y HTTPS de `APP_URL`. El comportamiento 307 de los formularios HTTP se conserva. Verificar que el `.env` de producción tenga `APP_URL=https://www.solodiscos.cl`; este cambio no reemplaza `.env`. Después de subir todos los archivos: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache`. No requiere migración. Verificar los XML en producción antes de enviarlos a buscadores.

Orden de trabajo recomendado: (1) verificar una propiedad de dominio en Google Search Console mediante el TXT que entregue Google y configurar Bing Webmaster Tools, (2) enviar el sitemap, revisar cobertura/canónico de una ficha CD y otra vinilo y seguir clics, impresiones y CTR orgánicos por URL/consulta, (3) depurar agrupaciones, títulos, formatos, condiciones e imágenes que dañen la comparación, (4) construir páginas útiles por artista a partir de identidades fiables y añadir enlaces desde álbumes y catálogo, (5) publicar guías propias basadas en preguntas reales y comparaciones, (6) conseguir menciones y enlaces editoriales de tiendas y comunidades, (7) medir rendimiento móvil y mejorar imágenes/consultas según mediciones, no por una puntuación aislada.

Priorizar consultas con intención concreta: artista + álbum + CD/vinilo + precio/Chile, después categorías y descuentos. El valor diferencial es la comparación real entre vendedores, disponibilidad e historial de precios, no copiar descripciones ni generar páginas repetitivas. Las métricas orgánicas de Search Console son distintas de los clics hacia vendedores registrados por SoloDiscos. No se instaló un rastreador publicitario ni se enviaron solicitudes de verificación sin acceso a las cuentas. Indexación y posiciones dependen del buscador y no están garantizadas.

### Estados del portal y Programa de Tiendas Asociadas

El administrador configura **Limitar tienda** y **Visibilidad del catálogo (%)** al editar cada tienda, accesible también desde el listado. Los valores aceptados son enteros de 0 a 100. Todas las tiendas existentes sin acuerdo activo comienzan en estado Libre; no se limita ninguna automáticamente al migrar. Los acuerdos activos se conservan.

| Función | Libre | Limitada | Asociada |
| --- | --- | --- | --- |
| Oportunidades | Todas, 25 por página | Hasta 5 al azar por visita | Todas, 25 por página |
| Solicitudes | Ocultas, sin acceso directo | Sección visible bloqueada | Acceso disponible |
| Plan y acuerdo | Oculto, sin acceso directo | Lectura y firma disponibles | Acuerdos firmados y documentación |
| Integración | Oculta, rutas bloqueadas | Oculta, rutas bloqueadas | Disponible |
| Estadísticas | Siempre | Siempre | Siempre |
| Catálogo público | Todos los productos aptos | Porcentaje configurado | Todos los productos aptos |

La asociación (`commercial_agreement_active`) tiene prioridad sobre `portal_limited`: restaura el 100% independientemente del porcentaje guardado y del estado del plugin. Revocar o rotar una clave no retira la asociación ni restringe oportunidades. El middleware verifica permisos en las rutas y en la API; ocultar enlaces no es el control de seguridad. La clave de una tienda que deja de estar asociada ya no habilita llamadas API.

`CatalogVisibility` calcula la cuota como **floor(productos aptos × porcentaje / 100)** por tienda, ordenados por ID ascendente. La selección se hace sobre el catálogo completo antes de búsqueda, formato o paginación y no cambia con cada visita. Se recalcula con cambios reales de elegibilidad (stock, identificación, precio o vigencia). No borra productos, historial ni clasificación. El portal privado conserva todos los productos y distingue **Limitada por plan** de falta de stock u otros motivos de despublicación. Se aplica a listado público, ficha, redirección externa, descuentos, descubrimiento, sitemap y muestras de rankings. La implementación usa funciones de ventana SQL: MySQL 8+ o MariaDB 10.2+; las pruebas usan también SQLite.

La muestra de oportunidades de una tienda limitada se guarda en su sesión y está vinculada a tienda, álbum, formato y condición. Los filtros, modo, número de página y parámetros falsificados solo pueden reducir la muestra; no habilitan otras filas. Entrar nuevamente desde el enlace del menú (sin filtros) crea una visita y una muestra nueva. Puede haber menos de cinco resultados si no hay suficientes comparables o si los filtros excluyen parte de la muestra. No se muestra paginación adicional.

### Firma simple y activación automática

El acuerdo versionado está en `app/config/partner-plan.php` (2026-11-28-v3). El representante firma desde su cuenta con correo verificado, declarando razón social/RUT de la tienda, nombre/RUT propio y facultades de representación, aceptando expresamente y confirmando su contraseña. Se valida el dígito verificador del RUT; esto no verifica la identidad ni las facultades de representación. No se usa ClaveÚnica, proveedor externo ni certificación notarial. La gestión notarial que SoloDiscos realice sobre sus integraciones es independiente. No se implementa carga de papeles firmados ni se contrata un servicio por firma.

El formulario exige un desafío de sesión por tienda con vigencia de 30 minutos y huella del contenido completo (incluido el paquete del plugin). Si cambia el texto o el paquete entre lectura y firma, debe revisarse nuevamente. El servidor guarda una copia inmutable del texto aceptado, la versión, los datos declarados, cuenta, correo, fecha y huellas en `partner_agreement_signatures`; nunca la contraseña. La firma y la activación se registran bajo bloqueo en una transacción. Repetir el envío no duplica el registro. El portal ofrece copia privada descargable HTML; puede imprimirse desde el navegador. El administrador puede consultar cada documento desde Editar tienda. No se afirman firma avanzada ni validación con un tercero.

El control administrativo anterior sigue disponible para registrar alternativamente un documento firmado fuera del portal, con referencia, fecha y auditoría de activación. Terminar desde el portal pasa la tienda a Limitada, conserva su porcentaje configurado y los comprobantes, y revoca la clave. No hay permanencia ni cobros automáticos. La solicitud de formalización antigua, si se usa, sigue siendo un registro no vinculante y no activa la asociación.

La comisión descrita continúa siendo del 4% sobre el producto derivado y pagado, después de descuentos, sin envío y con IVA del producto incluido; las devoluciones posteriores no reducen esa comisión. La identificación por línea derivada sigue pendiente: el plugin 1.2.0 atribuye pedidos, no cada producto del carrito. No debe usarse el total del pedido ni `commission_base` para liquidar esta comisión por producto. Los campos de importes conservan su función informativa anterior, sin activar facturación.

Despliegue desde `app/`, conservando `.env`: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan migrate --force`, `php artisan config:cache`, `php artisan queue:restart`. Las migraciones `2026_11_28_230000_add_store_portal_states` y `2026_11_28_231000_create_partner_agreement_signatures` agregan controles y comprobantes, sin borrar el catálogo. No es necesario actualizar el ZIP del plugin por este cambio. Verificación: `StorePartnerAccessTest`, `StorePortalTest`, `StoreIntegrationTest` y regresión completa de catálogo, descuentos, SEO y rankings.

## Descubrimiento SEO de artistas y tiendas

La portada usa una composición luminosa con fotografía de tornamesa generada para SoloDiscos, entregada en WebP de 76 KB y una variante de 27 KB para teléfono. `home-refresh.css` contiene el estilo de esta portada, cabecera y tarjetas; los accesos rápidos y buscadores mantienen las rutas y filtros existentes. No requiere bibliotecas externas ni nuevas tablas. Se conserva la estructura SEO y un solo encabezado H1 por página.

«Destacados para comparar» se alimenta de hasta diez álbumes/formato publicados con imagen, ordenados por número de tiendas distintas. Cada tarjeta usa el menor precio real entre sus ofertas disponibles y el número de vendedores distintos; las bajadas y precios anteriores solo se muestran cuando existe el historial correspondiente. No es una selección editorial semanal ni usa ventas o descuentos de ejemplo. El carrusel permite avanzar, retroceder y pausar, admite deslizamiento y teclado y respeta movimiento reducido. Los corazones de la referencia no se muestran porque no hay una función de favoritos implementada.

`/artistas` publica un directorio paginado de los artistas con discos disponibles. Cada grupo utiliza una clave estable derivada del normalizador existente y un nombre legible; las variantes reconocidas del nombre comparten página y un nombre de URL distinto redirige con 301 al vigente. La agrupación solo organiza la navegación: no modifica ni fusiona álbumes, ofertas o correcciones manuales. `/tiendas-de-discos` enlaza los catálogos públicos de las tiendas activas con ofertas disponibles; estas páginas no exponen cuentas, acuerdos, pedidos ni datos privados del portal.

Las fichas de álbum redirigen sus direcciones numéricas anteriores con 301 a las URL descriptivas documentadas al final y añaden migas de navegación, acceso al artista, cuatro álbumes relacionados del mismo artista y formato y enlaces al catálogo de cada vendedor. El regreso desde una ficha admite estas rutas locales, conserva filtros y restaura la posición con el mecanismo existente. Los directorios y catálogos enlazan las fichas mediante HTML y paginación, sin depender del buscador.

Las páginas de artistas y tiendas tienen títulos, descripciones, canónicas y datos estructurados CollectionPage/ItemList/BreadcrumbList. Los filtros de formato y las páginas sucesivas tienen canónica propia; búsquedas, filtros de condición y selecciones vacías son noindex/follow. No se inventan valoraciones ni se añaden ofertas Product/AggregateOffer para álbumes que pueden agrupar ediciones diferentes. La indexación y las posiciones dependen de Google; la web no ofrece garantías de ranking.

El índice `/sitemap.xml` incorpora `/sitemap-artistas-N.xml` (máximo 1.000 grupos por archivo) y `/sitemap-tiendas.xml`, además de las fichas y páginas existentes. Los directorios usan la misma disponibilidad pública del catálogo. El mapa de artistas se guarda comprimido durante cinco minutos para mantener pequeño el valor de caché de MySQL; no requiere IA, nuevos servicios ni cambios de base de datos.

Despliegue: subir todos los archivos nuevos y modificados, conservar `.env` y ejecutar desde `app`: `php artisan route:clear`, `php artisan view:clear` y `php artisan config:cache`. No hay nuevas migraciones. Mantener el sitemap principal ya enviado en Search Console; Google encontrará los archivos nuevos desde ese índice. Comprobar directorios, una ficha de artista, una tienda, sus filtros y los sitemaps después de desplegar.

Despliegue: subir todos los archivos y el ZIP, conservar .env y ejecutar desde app: php artisan config:clear, php artisan migrate --force, php artisan route:clear, php artisan view:clear, php artisan config:cache. La migración 2026_11_27_210000_add_partner_plan_requests agrega datos de solicitud/firma/término y las bases de productos, sin borrar pedidos. Actualizar también el plugin instalado en WordPress con el nuevo ZIP. Validación: StorePartnerAccessTest, StoreIntegrationTest y los scripts plugin-smoke.php/plugin-render.php.


## URL descriptivas y permanencia de fichas

Las fichas públicas usan `/album/{artista-y-album}/vinilo` y `/album/{artista-y-album}/cd`. El identificador numérico sigue siendo la clave interna, incluidas las estadísticas y referencias de las ofertas. `AlbumUrl` centraliza los enlaces de catálogo, artistas, descuentos, rankings y portal. Los nombres de URL se guardan en `albums.slug`, con índice único: se normalizan tildes, espacios y signos y, ante colisiones entre álbumes distintos, se añaden `-2`, `-3`, etc. No se crea un álbum por tienda: se conserva la agrupación y la unicidad existentes de `match_key`. Cambiar el título no cambia una URL ya asignada. La migración rellena el catálogo existente por ID, sin borrar ni fusionar registros. El CD y el vinilo comparten el nombre del álbum y tienen direcciones propias por formato.

Las direcciones numéricas anteriores, con o sin formato, redirigen mediante 301 al destino final. La variante textual `/vinyl` también redirige a `/vinilo`. Se conservan los parámetros de navegación y filtros en las redirecciones; las canónicas y el sitemap usan la dirección limpia. Los formatos inexistentes y los álbumes desconocidos mantienen 404. Los enlaces HTML y JSON-LD usan las nuevas direcciones.

Las fichas de álbum/formato identificadas con ofertas verificadas se conservan con HTTP 200 cuando no quedan ofertas vigentes por agotamiento, antigüedad o desaparición de la oferta del origen. Conservan artista, título, formato y portada cuando existe, indican «Sin ofertas disponibles» y no presentan precios históricos como actuales ni enlaces de compra sin vigencia. Vuelven a mostrar ofertas cuando hay reposición. Un filtro sin coincidencias muestra un estado vacío y mantiene `noindex, follow`. Las fichas sin stock permanecen en los sitemaps de discos; estos siguen agrupando álbum/formato y limitados a 1.000 fichas. Los directorios y las tarjetas del catálogo continúan mostrando disponibilidad vigente. Si el artista ya no tiene un directorio disponible, la ficha enlaza a su búsqueda en el catálogo para evitar un enlace roto.

Los productos excluidos y las tiendas inactivas no habilitan fichas de respaldo. Las ofertas de tiendas limitadas se incluyen únicamente si pasan las reglas de publicación; la recuperación de ofertas antiguas se restringe a tiendas con visibilidad completa para no exponer productos ocultos por cuota. Este cambio no añade datos estructurados Product/AggregateOffer ni modifica las reglas de identificación de ediciones.

Despliegue desde `app/`, conservando `.env`: subir los archivos, ejecutar `php artisan migrate --force`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache` y `php artisan queue:restart`. La nueva migración es `2026_11_29_000000_add_album_slugs`; debe ejecutarse antes de atender solicitudes con el código nuevo. Mantener el mismo `/sitemap.xml` en Search Console. Verificar una redirección numérica, una ficha CD, una vinilo y una sin stock antes de solicitar rastreo. No se utiliza la herramienta de cambio de dirección de dominio porque el dominio no cambia.

Pruebas: `AlbumUrlsTest` cubre redirecciones 301, canonical limpio, colisiones de nombres, estabilidad tras correcciones, migración de álbumes existentes, agotados/reposición, ofertas vencidas/ausentes y exclusiones por visibilidad. La regresión de catálogo, SEO, navegación, descuentos, estadísticas y portal utiliza las URL nuevas.

## Detalle de clics hacia tiendas

Desde las estadísticas del administrador y del portal se abre **Ver detalle de clics**. Los contadores de clics por tienda y producto también enlazan al detalle filtrado. Las rutas son `/admin/estadisticas/clics` y `/tiendas/estadisticas/clics`. Se muestran fecha y hora de Chile con segundos, publicación, tienda (administrador), dominio de referencia o UTM de origen, campaña/medio, rutas de entrada y salida sin consultas, dispositivo, navegador y sistema operativo. La referencia puede estar oculta por el navegador; no se infiere país, identidad ni procedencia verificada. Los filtros admiten fechas, formato, tienda (administrador) y publicación; hay paginación de 30 registros.

La IP se cifra con APP_KEY en `outbound_clicks.ip` y solo se consulta completa desde administración. El portal selecciona exclusivamente registros propios y nunca carga la IP completa; recibe IPv4 enmascarada o prefijo IPv6 /48. Conservar APP_KEY al desplegar. Se utiliza la IP de la conexión reconocida por Laravel: no se confía en cabeceras reenviadas arbitrarias ni se consulta geolocalización externa. No se almacena el agente de navegador completo. La fuente se conserva en la sesión hasta 30 minutos y se actualiza ante otra referencia externa o UTM. Se aplican las mismas exclusiones y deduplicación de 60 segundos que a los contadores actuales.

Los detalles se conservan 30 días, se ocultan de las consultas al vencer y `clicks:prune` los elimina diariamente mediante el programador existente. Los agregados históricos permanecen. El detalle empieza al desplegar; no se inventan datos anteriores. Una falla al registrar detalles no interrumpe la redirección a la tienda.

Despliegue desde `app/`: `php artisan config:clear`, `php artisan migrate --force`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache`. Es necesaria la migración `2026_11_28_235000_create_outbound_clicks`. Mantener activo el cron que ejecuta `php artisan schedule:run` cada minuto; verificar con `php artisan schedule:list`. Para probar clics reales usar una sesión privada sin ingreso de administrador/tienda y un navegador normal. Pruebas: ClickDetailsTest, EngagementTest, StatisticsTest, StorePortalTest y PublicPoliciesTest.

## Formulario de contacto público

`GET /contacto` muestra el formulario y `POST /contacto` envía los mensajes mediante el SMTP configurado en **Administración → Correo SMTP**. El destinatario fijo es `contacto@solodiscos.cl` (`app/config/contact.php`); el correo del visitante se utiliza como Reply-To, conservando el remitente autorizado por SMTP. Los motivos disponibles son consulta general, privacidad/datos personales, corrección de información y seguridad. No hay cargas de archivos ni selección del destinatario por el navegador.

El formulario requiere nombre, correo válido, mensaje de 10 a 6.000 caracteres y aceptación del uso de los datos para responder. Incluye CSRF, campo trampa y límite independiente de tres envíos por IP cada diez minutos. El contenido se transmite como texto plano. Si el envío falla, se conserva la consulta para reintentar, se informa el correo directo y no se muestran credenciales o errores internos del transporte. No se crea una tabla de mensajes; las consultas recibidas se gestionan en el buzón indicado.

Contacto se enlaza en el pie de página, las políticas de privacidad, seguridad e información para tiendas, y el sitemap. Las páginas públicas no contienen notas editoriales de tareas pendientes. Las cookies de sesión se describen con el plazo configurado mediante SESSION_LIFETIME. Validación con ContactTest, PublicPoliciesTest y SeoTest; Mail::fake comprueba destinatario y Reply-To sin enviar correos reales. La entrega final requiere que el SMTP del servidor esté habilitado y que exista el buzón de destino.

Despliegue: actualizar desde GitHub y ejecutar desde app/: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache`. No requiere migraciones ni cambios en el plugin WooCommerce.


### Tocadiscos

`php artisan stores:add-tocadiscos --scrape` registra `https://tocadiscos.cl` como WooCommerce y encola su extracción sin duplicar el dominio ni sobrescribir una condición configurada manualmente. Usa su logo público; la condición queda sin especificar si no hay evidencia. El clasificador conserva solo CD/vinilo y excluye formatos y artículos ajenos al catálogo.

Su Store API pública acepta `page` y `stock_status`, pero responde HTTP 403 al parámetro `per_page`. La configuración por dominio omite ese parámetro, utiliza sus páginas predeterminadas de diez productos y permite hasta 2.000 páginas, con el mismo límite de 20.000 productos de origen. Cada lote procesa hasta 50 páginas y encola la continuación del mismo recorrido, conservando el cursor, el comienzo del ciclo, el contador y las observaciones. Los ausentes solo se concilian al terminar todo el recorrido; una interrupción o un lote intermedio no convierte ausencias en ventas. Los demás dominios mantienen sus peticiones habituales.

Requiere la migración `2026_11_30_160000_add_scrape_continuation_state`, recargar la configuración y reiniciar los trabajadores. La primera comprobación local importó 30 productos reales de tres páginas (28 publicados y dos pendientes de identificar artista/álbum), verificó precios CLP y formatos CD/vinilo, y dejó la continuación desde la página 4 en cola. Esto no equivale a una extracción completa de los 10.122 productos informados por la tienda en esa consulta.


### Avisos de reducción de visibilidad

Al guardar una reducción efectiva de visibilidad de una tienda activa desde la administración, se crea un registro en `store_visibility_notices` y, si hay destinatario, un trabajo `SendStoreVisibilityNotice` en la cola existente. Guardar el mismo porcentaje, aumentarlo o configurar una cuota que no se aplica por tener acuerdo activo no repite el aviso. No se envían avisos retroactivos al instalar la migración.

El correo utiliza el SMTP de Administración → Correo SMTP. El campo «Correo para avisos de la tienda» de su edición tiene prioridad; si está vacío se utiliza la primera cuenta verificada cuyo dominio todavía coincide con la tienda. No se deducen direcciones. Si falta un correo, el aviso queda pendiente y puede encolarse desde el historial después de guardar el destinatario.

La copia conserva porcentaje, nombre, período de 60 días hasta la fecha, inicio efectivo de medición, consultas de fichas donde apareció esa tienda, clics de salida, producto con más clics y publicaciones aptas/visibles. No usa IP ni datos de compradores. Los totales proceden de `engagement_days`; no se presentan como personas únicas, ventas o conversiones proyectadas. Se omiten el producto destacado y las afirmaciones de interés si no hay actividad que las respalde. El enlace abre `/tiendas/plan` y, tras iniciar sesión o verificar el correo, vuelve al acuerdo sin activarlo automáticamente.

En Editar tienda → Avisos de visibilidad se puede consultar la copia, el destinatario, la fecha y el estado, y reintentar avisos pendientes o fallidos. Un aviso ya enviado no se reenvía desde ese control; los trabajos duplicados se omiten y los avisos superados por un cambio de estado se cancelan antes de enviarse. Un fallo SMTP queda registrado sin revertir la configuración de la tienda. Si se interrumpe un envío, hay que comprobar la recepción antes de reintentar. «Enviado» significa aceptación por SMTP, no entrega en bandeja ni lectura.

Despliegue: ejecutar `php artisan migrate --force`, limpiar vistas/rutas, reconstruir la configuración y `php artisan queue:restart`. Mantener el trabajador automático o usar Procesar pendientes. La migración añade `stores.contact_email` y la tabla de avisos; no modifica `.env` ni envía mensajes por sí sola.


### Diseño de catálogos públicos por tienda

El directorio `/tiendas-de-discos` muestra todas las tiendas activas, incluidas las que todavía no tienen publicaciones disponibles. En esos casos la ficha muestra un estado vacío; las cuotas y los requisitos de publicación siguen aplicándose a los productos. Las tiendas pausadas quedan fuera. Las fichas vacías se marcan `noindex, follow` y no entran en el sitemap de tiendas hasta tener publicaciones disponibles. La cola de extracciones no determina la presencia de una tienda activa en el directorio.

El directorio usa tarjetas compactas de cuatro columnas en escritorio amplio y una en teléfono, sin comuna ni ubicación. Incluye logo, nombre y contadores enlazados de CD/vinilo. Una consulta agrupada cuenta álbumes distintos por tienda/formato con los mismos requisitos públicos del catálogo, evitando contar dos veces publicaciones del mismo disco. Admite búsqueda por nombre y orden A–Z o por más productos. Las búsquedas y órdenes alternativos no se indexan. Los logos ausentes o que no cargan muestran la inicial. Comprobado localmente en Chrome de escritorio y móvil de 400 px; no requiere migración.

Las páginas `/tiendas-de-discos/{id}/{slug}` utilizan `discovery/store.blade.php`, sus tarjetas específicas y `store-catalog.css`. Incluyen logo real, fondo de tocadiscos existente, contadores públicos de álbum/formato distintos, filtros de artista/álbum, formato y condición, y orden por reciente incorporación, precio de la propia tienda, artista o álbum. El encabezado resume el catálogo público completo; el listado y su contador respetan los filtros. En escritorio amplio se muestran cinco columnas; en teléfono, dos.

Las tarjetas conservan el precio y portada de la tienda visitada y cuentan las otras tiendas con ofertas públicas del mismo álbum/formato, aplicando la condición seleccionada. Varias publicaciones de una misma tienda cuentan una vez. «Precio único» significa que solo se encontró una tienda disponible en el catálogo monitoreado; no afirma exclusividad nacional. Cada tarjeta abre la ficha comparativa y conserva filtros, orden y página en `return_to`. Las publicaciones ocultas por cuota, inactivas o agotadas no inflan los contadores públicos. Los órdenes alternativos se marcan `noindex, follow`; las URLs principales y filtros de formato mantienen su canónica según la política SEO existente.

Se verificó localmente con Punto Musical en Chrome de escritorio y vista móvil de 400 px, incluidos filtro CD y ordenación ascendente. La comprobación utilizó datos locales (7.793 álbumes/formatos: 4.163 CD y 3.630 vinilos), no afirma que coincidan con la extracción más reciente de producción. No requiere migración.


### Subir logos desde administración

En Editar tienda → Redes sociales se pueden guardar enlaces HTTPS de Instagram, Facebook, TikTok y YouTube. Solo se muestran los configurados, con iconos junto al nombre en el catálogo de la tienda y apertura en otra pestaña. Se valida el dominio de cada red; vaciar el campo elimina el enlace. Requiere `2026_11_30_200000_add_store_social_links` (`php artisan migrate --force`).

Los contadores de CD y vinilo del encabezado enlazan al filtro correspondiente; Productos disponibles elimina el filtro de formato. Conservan búsqueda, condición y orden, reiniciando la página. Los contadores mantienen el total público de la tienda. Pruebas: `StoreSocialLinksTest` y `StoreCatalogueDesignTest`.

El formulario de creación/edición de tiendas admite «Subir logo desde el equipo» (PNG, JPG o WebP, hasta 2 MB y 3000 × 3000 píxeles). El archivo se aplica al guardar y tiene prioridad sobre la URL escrita. Sin archivo nuevo, se mantiene el comportamiento de la URL y del botón Extraer logo del sitio.

Se decodifica y vuelve a generar como PNG de hasta 600 píxeles, manteniendo proporciones y transparencia y eliminando los metadatos y bytes originales. Se guarda con un nombre aleatorio en `storage/app/private/store-logos`; una ruta pública restringida a esos PNG los sirve con tipo fijo, `nosniff` y caché larga. La subida requiere administración autenticada. No requiere `storage:link`, migración ni cambios en `.env`. Los archivos subidos quedan fuera de Git y deben incluirse en los respaldos del almacenamiento. Los logos anteriores se conservan para no romper referencias ya publicadas.

### Elevenstore (PrestaShop)

`php artisan stores:add-elevenstore --scrape` registra `https://elevenstore.cl/elevenstore` con su logo público y encola la extracción de las categorías Vinilos y CD. Es idempotente y detecta registros existentes del dominio; si ya existe con otra plataforma, solicita revisar su configuración. El conector PrestaShop está adaptado específicamente a Elevenstore, no a cualquier tienda de esa plataforma.

Consulta páginas públicas de 60 productos y sus fichas para obtener precio actual en CLP, portada, descripción, identificadores y cantidades cuando la tienda las publica. Conserva el título completo y utiliza coincidencias comprobables con artistas/álbumes del catálogo; los casos ambiguos quedan pendientes. La condición queda sin especificar cuando el origen no aporta evidencia. No importa agotados históricos desconocidos; los productos ya registrados sí se actualizan aunque se agoten. Reutiliza el seguimiento de cantidades, bajas, reposiciones y precios existente.

Cada página guarda su avance y encola la siguiente automáticamente, hasta terminar ambas categorías. Valida totales, paginación e identificadores; una respuesta incompleta, repetida, ajena al origen o con variantes no soportadas interrumpe el recorrido sin convertir ausencias en ventas. Un recorrido nuevo reinicia la consulta de categorías. Los ausentes solo se concilian tras completar todo el catálogo. No ejecuta JavaScript del proveedor ni conserva tokens de sesión/carrito.

La comprobación local de la primera página real importó 33 productos con cantidades: 32 publicados y uno pendiente de identificación. La continuación quedó en cola; esto no equivale a completar las 3.168 publicaciones de vinilos y 2.686 de CD informadas durante la revisión. Las cantidades del origen pueden cambiar.

Despliegue: actualizar archivos, ejecutar `php artisan migrate --force` (usa la migración existente de `continuation_state`, sin añadir otra), limpiar vistas/rutas, reconstruir configuración y reiniciar trabajadores con `php artisan queue:restart`. Después ejecutar `php artisan stores:add-elevenstore --scrape` y mantener el trabajador o cron configurado. No modifica `.env`. Pruebas: `PrestashopCatalogTest`, `TocadiscosTest`, `CdmaniaCatalogTest` y `StockQuantitiesTest`.

### Asistente de búsqueda con GPT-5.4 mini

La interfaz pública se presenta como «Asistente virtual», con burbujas de mensajes y respuestas conservadas mientras la página permanece abierta. «Nueva conversación» limpia la vista y reinicia los filtros al siguiente envío. El aviso de privacidad enlaza al detalle del procesamiento con OpenAI. No se presentan marcas «IA» en el botón o cabecera pública.

La revisión de producción confirmó que «queeen greathits» devuelve CDs reales de Queen y que «Blux» se corrige a Blur. Se verificó el diálogo publicado a 1440 y 400 px, sin desbordamiento y con el formulario visible. Se detectó y corrigió además la búsqueda de títulos compartidos sin artista: si los resultados corresponden a músicos diferentes, pregunta «¿De qué artista lo buscas?» antes de mostrar precios. El siguiente mensaje conserva el álbum y sus filtros como contexto de aclaración. Esta corrección adicional requiere desplegar archivos, sin migración.

La búsqueda admite equivalencias de «Grandes éxitos», «Great Hits», «Greatest Hits» y sus formas unidas como «greathits», sin renombrar ni fusionar álbumes o ediciones. Cuando no hay resultados, `DiscSearchSpelling` contrasta artista y título con nombres del catálogo público, usando normalización y distancia de edición acotada. Una única mejor coincidencia puede corregirse e informarse (por ejemplo, queeen → Queen); los candidatos empatados se presentan en una pregunta con botones. Las opciones se conservan del lado del servidor, caducan a los 30 minutos y pueden elegirse por botón, nombre exacto o número mostrado por orden (1–5). Esa selección no realiza otra llamada pagada. Las correcciones nunca quitan formato, condición, vendedor o presupuesto. Los títulos de ofertas ocultas no se ofrecen como sugerencias. No es un corrector universal ni garantiza resolver cualquier falta de escritura. Validado con nombres ambiguos, equivalencias, filtros, caducidad y el catálogo local real de Queen; no se enviaron consultas pagadas en esta revisión.

Administración → Chatbot IA (`/admin/chatbot`) permite guardar una clave exclusiva de OpenAI, activar el asistente y configurar presupuesto mensual en USD y máximo global diario de solicitudes. Por defecto queda apagado, con US$10 mensuales y 100 solicitudes diarias. La clave se cifra con APP_KEY, se oculta en serializaciones y no se rellena ni se conserva en entradas anteriores de formularios. Conservar APP_KEY al desplegar. No modifica `.env`; requiere `2026_11_30_210000_create_ai_chat_settings`.

El botón «Buscar con IA» aparece solo cuando hay configuración activa, en las páginas públicas de catálogo/comparación, descuentos, rankings y directorios. El diálogo se adapta al teléfono y permite iniciar una búsqueda nueva. La API Responses de OpenAI (`gpt-5.4-mini`, sin razonamiento, máximo 400 tokens de salida, `store:false`) interpreta una consulta de hasta 600 caracteres y los filtros anteriores en un esquema JSON estricto. No recibe el catálogo, datos de pedidos ni credenciales del visitante. Se valida la respuesta otra vez en el servidor; no se ejecuta SQL ni se navega a URLs generadas por el modelo. Las consultas generales, rechazos, respuestas incompletas y errores no inventan productos o precios.

Una consulta a las ofertas públicas en CLP aplica artista/álbum, formato, condición, presupuesto y tienda solicitados. Muestra hasta cinco álbumes/formatos por menor precio y, para cada uno, las tres tiendas distintas más baratas incluyendo todos los empates del tercer puesto. Escoge el precio más bajo por tienda, indica condición y diferencias, respeta cuotas de visibilidad, stock y vigencia, y enlaza a `/ir/{offer}` para registrar las salidas con el mecanismo existente. «Ver ficha y comparación» abre la ficha general, que puede incluir alternativas fuera del presupuesto o vendedor pedidos al asistente. Las portadas y nombres proceden del catálogo; el navegador los representa con nodos de texto, sin insertar HTML de la IA.

Los últimos filtros permanecen en la sesión hasta 30 minutos de inactividad para continuaciones como «¿y en CD?». No se guarda una tabla de mensajes; `ai_chat_usage` solo conserva contadores diarios y costo estimado agregado. La política de privacidad explica el envío voluntario a OpenAI y distingue `store:false` de sus posibles registros técnicos.

Antes de cada llamada se bloquea la configuración y se reserva US$0,02 del presupuesto para evitar que solicitudes simultáneas lo omitan; también se cuenta contra el límite diario. Una respuesta completa con uso informado ajusta esa reserva a los tokens facturados (entrada US$0,75 y salida US$4,50 por millón, sin descontar caché). Los errores conservan la reserva por posible consumo; no se reintentan llamadas automáticamente. Es un control propio del asistente, no una conciliación fiscal ni un límite de toda la cuenta OpenAI. Las tarifas deben revisarse si cambia el precio del modelo. El endpoint tiene CSRF y límite adicional de diez peticiones por minuto/IP. El buscador habitual permanece disponible si la IA está apagada, falla o alcanza sus límites.

Despliegue desde `app/`: `php artisan config:clear`, `php artisan migrate --force`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache`. Después configurar clave/facturación de API en Administración → Chatbot IA. El chatbot no requiere un trabajador de cola. Validación con `AiChatTest`, `PublicPoliciesTest`, `SeoTest` y `DiscoverySeoTest` (25 pruebas), y Chrome local de escritorio/400 px con respuestas simuladas. No se realizó una llamada pagada real; queda pendiente comprobarla con la clave del servidor.

### Revisión SEO del 1 de diciembre de 2026

Primero se corrigieron robots y origen canónico. `robots.txt` bloquea el portal privado con reglas de raíz exacta, raíz con query y subrutas, permitiendo `/tiendas-de-discos` y sus fichas. El middleware incorpora artistas, tiendas públicas, contacto y opiniones a las redirecciones 301 para GET/HEAD a HTTPS y al host de APP_URL. Los formularios privados conservan 307 para no perder el método/cuerpo. No modifica APP_URL ni `.env`.

Las fichas mantienen `MusicAlbum` y añaden el artista. `ProductSeo` añade Product/Offer cuando hay una única publicación identificable con portada real; para agrupar varias exige código de barras válido compartido, mismo formato y condición y números de catálogo sin conflicto. El SKU interno no se usa como identificador universal. Deduplica vendedores por su menor precio para AggregateOffer y omite el marcado de producto cuando la edición es incierta, no hay ofertas públicas o no hay portada. No inventa reseñas, valoraciones ni GTIN; no presenta a SoloDiscos como vendedor. Esto habilita una descripción estructurada prudente, sin garantizar resultados enriquecidos ni sustituir la revisión de ediciones.

Catálogo y descuentos responden 404 para páginas de paginación inexistentes; la primera página de una búsqueda sin resultados sigue disponible. Las fichas añaden un resumen visible de precios por tienda, con rangos obtenidos de las ofertas públicas, y dimensiones/prioridad de carga de la portada. Las URLs de álbumes vacíos tras una agrupación aprobada en Portadas redirigen 301 al destino solo si el historial aprobado y las ofertas actuales públicas lo confirman; no se fusiona ningún disco automáticamente ni se cambian nombres/ediciones en lote. Al deshacer la agrupación se deja de aplicar la redirección. Se conservan los filtros y return_to. Destinos ambiguos o privados no generan redirección.

La migración `2026_12_01_000000_add_offer_seo_updated_at` añade una marca nullable de cambios de contenido en ofertas, sin asignar fechas ficticias al catálogo anterior. El modelo la actualiza por cambios de información visible (incluidos precio, disponibilidad e identificadores), no por cada checked_at o cantidad. El sitemap combina esa marca con cambios registrados del álbum, en ISO 8601 UTC, y omite fechas cuando no hay evidencia. Una comprobación repetida del mismo producto no renueva lastmod. El marcado de ausentes después de una extracción completa también actualiza la marca. Las URLs descriptivas y la conservación de fichas agotadas siguen vigentes.

En rendimiento se eliminan consultas de logos y banners fuera de la portada, se consulta una sola portada de CD ordenada por ID en lugar de ordenar por comprobaciones, y se seleccionan tiendas públicas mediante una subconsulta no correlacionada. No se cachea HTML con sesiones/CSRF ni se retienen ofertas ocultas por cuota. La medición local del conjunto real de datos pasó aproximadamente de 10,1 a 6,2 segundos en portada; no es una medición de Core Web Vitals ni garantiza ese tiempo en GoDaddy. Siguen pendientes las mediciones de campo/Search Console y el enriquecimiento editorial o Discogs, que no se inventa ni se implementa sin su integración correspondiente.

Despliegue: `git pull --ff-only origin main` desde la raíz del repositorio; luego desde `app/`: `php artisan config:clear`, `php artisan migrate --force`, `php artisan route:clear`, `php artisan view:clear`, `php artisan config:cache`, `php artisan queue:restart`. La migración debe ejecutarse antes de reanudar extracciones con el código nuevo. Los cambios se verifican con SeoCrawlingTest, ProductionHttpsTest, SeoTest, SeoProductAndFreshnessTest, AlbumUrlsTest, DiscoverySeoTest, StoreCatalogueDesignTest, DiscountsTest, CatalogTest, CoverReviewTest, StockQuantitiesTest y PrestashopCatalogTest. Después del despliegue comprobar robots, redirecciones y sitemap en producción y solicitar validación del bloqueo en Search Console.

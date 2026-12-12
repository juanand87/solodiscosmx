<?php

return [
    'updated_at' => '2 de diciembre de 2026',
    'pages' => [
        'compras' => [
            'title' => 'Cómo funciona SoloDiscos y las compras',
            'label' => 'Cómo funcionan las compras',
            'intro' => 'Comparas en SoloDiscos.com.mx y compras directamente en el sitio de cada tienda.',
            'sections' => [
                ['title' => 'Nuestro papel', 'paragraphs' => [
                    'SoloDiscos.com.mx es un buscador y comparador de publicaciones de CDs y vinilos de tiendas independientes. No vendemos los discos, no recibimos los pagos de tus compras, no procesamos pedidos y no reservamos existencias.',
                    'Al seleccionar «Ver tienda» o «Ver en tienda», accederás al sitio del vendedor. La compra se realiza allí, con los medios de pago y las condiciones que informe esa tienda.',
                ]],
                ['title' => 'Antes de comprar', 'items' => [
                    'Confirma en la tienda el precio final, la disponibilidad y el costo de envío o retiro. Los precios del comparador se expresan en pesos mexicanos (MXN); el envío no está incluido en la comparación.',
                    'Revisa la edición, el prensado, el color, el número de discos y los contenidos adicionales. Una misma agrupación puede reunir ediciones diferentes del mismo álbum y formato.',
                    'Comprueba si el producto es nuevo o usado y, especialmente en los usados, el estado del disco y de la carátula. «Sin especificar» significa que no hemos podido determinar la condición.',
                    'Lee la descripción del vendedor. Las imágenes son referenciales y pueden corresponder a otra presentación del álbum.',
                ]],
                ['title' => 'Precios y disponibilidad', 'paragraphs' => [
                    'Consultamos los catálogos de forma periódica; la información no se actualiza en tiempo real. Un producto puede cambiar de precio o agotarse entre la última extracción y tu visita. Mostrarlo en SoloDiscos no confirma ni garantiza una reserva o una venta.',
                    'Si encuentras una diferencia, verifica la información con el vendedor antes de pagar. Una discrepancia en SoloDiscos no confirma por sí sola las condiciones de una compra en la tienda.',
                ]],
                ['title' => 'Pedidos, envíos y posventa', 'paragraphs' => [
                    'El vendedor gestiona el pago, el comprobante de compra, la entrega, los cambios, las devoluciones y las garantías, conforme a la normativa aplicable. Las consultas sobre un pedido deben dirigirse a la tienda en la que lo realizaste.',
                    'SoloDiscos no procesa tu pedido ni puede cancelarlo o devolver el pago. Esto no limita los derechos que te reconoce la ley ni excluye las obligaciones que correspondan a SoloDiscos por su propio servicio de información.',
                ]],
            ],
        ],
        'transparencia' => [
            'title' => 'Transparencia y metodología',
            'label' => 'Transparencia y rankings',
            'intro' => 'Explicamos qué comparamos, cómo ordenamos las tiendas y cuáles son los límites de los resultados.',
            'sections' => [
                ['title' => 'Qué incluye el catálogo', 'paragraphs' => [
                    'Mostramos publicaciones de las tiendas incorporadas al comparador. La cobertura no representa necesariamente a todas las tiendas ni a todos los discos del mercado. La incorporación de una tienda no certifica su calidad de servicio ni implica una alianza comercial.',
                    'La cobertura de una tienda puede estar sujeta a una cuota de publicaciones configurada por SoloDiscos. Las tiendas limitadas conocen ese porcentaje en su portal y recuperan la publicación de todos sus productos aptos al incorporarse al Programa de Tiendas Asociadas. Esta cuota puede reducir las alternativas visibles; no altera los precios ni agrega puntos al ranking.',
                    'La identificación de artista, álbum, formato y condición utiliza reglas automáticas y puede recibir correcciones manuales. La comparación de portadas ayuda a proponer agrupaciones; una portada parecida no prueba que dos ediciones sean idénticas.',
                ]],
                ['title' => 'Cómo calculamos el Top 10', 'items' => [
                    'Comparamos el mismo álbum, formato y condición en al menos dos tiendas. Nuevos y usados se comparan por separado; los productos de condición desconocida quedan fuera del ranking de precios.',
                    'Para cada producto tomamos la oferta más económica de cada tienda. Dividimos su precio por la mediana de los precios de las otras tiendas y calculamos la mediana de esas relaciones para ordenar las tiendas.',
                    'Cada tienda necesita al menos 100 productos comparables para recibir posición. Usamos todos los comparables elegibles, no una selección fija de 100. La muestra puede ser diferente para cada tienda y cambia con los filtros.',
                    'Solo participan publicaciones de tiendas activas, con álbum, formato y precio válidos, disponibles y comprobadas en las últimas 72 horas. Una condición o identidad sin resolver puede reducir la muestra.',
                ]],
                ['title' => 'Qué significan las estrellas', 'paragraphs' => [
                    'Las estrellas representan la posición dentro del Top 10: el primer puesto recibe 5 y el décimo 3, con una progresión gradual. Si participan menos de diez tiendas, mantenemos la escala por posición. No son valoraciones de clientes, notas de seguridad ni una evaluación de la atención o el despacho.',
                    'El porcentaje de precio relativo muestra la diferencia del índice respecto de la referencia. Una mejor posición no significa que esa tienda tenga el menor precio para todos los productos ni para tu compra concreta.',
                ]],
                ['title' => 'Precios mínimos, empates y diferencias', 'paragraphs' => [
                    '«Productos más baratos que otras tiendas» cuenta los productos comparables en los que una tienda comparte o tiene el precio mínimo. Incluye empates; no significa que sea siempre más barata que todas las demás.',
                    'Las tarjetas de comparación muestran hasta tres tiendas distintas, ordenadas por precio, y reconocen los empates en el mejor precio. Si hay más alternativas, puedes verlas en «Ver todas las tiendas». Un empate con más de tres tiendas puede continuar en ese listado completo.',
                    '«Ahorra hasta» expresa la diferencia entre el menor y el mayor precio de las alternativas mostradas. No es un descuento histórico ni garantiza que las ediciones sean idénticas. El envío no forma parte del cálculo.',
                    'Las bajadas de precio históricas se calculan con las observaciones que registra SoloDiscos de una publicación de la misma tienda. Una diferencia entre tiendas y una bajada histórica son medidas distintas. En «Descuentos» comparamos el precio actual con el primer precio positivo registrado con moneda MXN identificada: (primer precio − precio actual) / primer precio × 100. Mostramos la fecha de referencia; no necesariamente coincide con la incorporación inicial si los registros más antiguos carecen de moneda. Solo aparecen bajadas vigentes con stock y comprobación en las últimas 72 horas. No implica una promoción oficial de la tienda. El historial se consulta por publicación, no por todas las ediciones del álbum juntas.',
                ]],
            ],
        ],
        'privacidad' => [
            'title' => 'Privacidad y uso de cookies',
            'label' => 'Privacidad y cookies',
            'intro' => 'Conoce qué información se utiliza cuando buscas y comparas discos en SoloDiscos.com.mx y cómo controlar los datos de tu navegación.',
            'sections' => [
                ['title' => 'Navegar y buscar discos', 'paragraphs' => [
                    'Puedes explorar el catálogo, buscar artistas y álbumes y comparar precios sin crear una cuenta de comprador. SoloDiscos no solicita datos bancarios ni números de tarjetas para usar el buscador.',
                    'Para entregar las páginas y proteger el servicio se procesa información técnica de la conexión, como dirección IP, fecha, página solicitada y navegador. Las búsquedas y los filtros forman parte de las direcciones de las páginas; evita escribir datos personales o sensibles en el buscador.',
                    'La información técnica se utiliza para mantener el funcionamiento del sitio, detectar abusos y resolver errores. El proveedor de alojamiento interviene en la entrega de las páginas y en los registros del servidor.',
                    'Si solicitas un aviso de disponibilidad, guardamos tu correo cifrado y el álbum y formato elegidos. Te enviamos un correo para confirmar la solicitud y, tras tu confirmación, podemos avisarte cuando detectamos una oferta disponible. El aviso no te suscribe a publicidad ni a novedades. Si marcas además la casilla opcional de noticias y novedades, al confirmar tu correo activas esa suscripción independiente, que puedes cancelar con su enlace de baja. Puedes cancelar el aviso desde sus correos. Al revisar y mantener las solicitudes eliminamos las no confirmadas de más de siete días y las canceladas o notificadas de más de treinta días. Las alertas activas se conservan hasta que se envían o cancelas.',
                ]],
                ['title' => 'Aplicación móvil SoloDiscos', 'paragraphs' => [
                    'La aplicación permite buscar y comparar discos sin crear una cuenta. Guarda favoritos, historial reciente y algunos resultados públicos en el teléfono. Puedes borrarlos desde Información de SoloDiscos o al desinstalar la aplicación. Los datos guardados pueden estar desactualizados; las fichas consultan los precios y la disponibilidad al servidor.',
                    'Para las estadísticas de consultas se utiliza un identificador aleatorio que cambia diariamente y sirve para filtrar repeticiones. No se utiliza el identificador publicitario del dispositivo. Al abrir un enlace externo se aplican las mismas mediciones de clics que en el sitio. La información técnica necesaria para atender y proteger las solicitudes se procesa como en la web.',
                    'Los mensajes del asistente virtual se procesan con OpenAI mediante el servidor de SoloDiscos. No incluyas datos personales. La conversación de la aplicación permanece en memoria durante su uso y caduca tras treinta minutos de inactividad. Las compras y pagos se realizan en los sitios de los vendedores.',
                ]],
                ['title' => 'Asistente de búsqueda con IA', 'paragraphs' => [
                    'Si eliges usar el asistente, enviamos tu mensaje y los últimos filtros de esa conversación a la API de OpenAI para interpretar artista, álbum, formato, condición, vendedor y presupuesto. No incluyas nombres, correos, contraseñas ni datos sensibles. Puedes utilizar el buscador convencional sin enviar consultas al asistente.',
                    'Los precios y resultados se obtienen del catálogo público de SoloDiscos. Guardamos temporalmente los filtros y las opciones de aclaración de la conversación en tu sesión durante hasta 30 minutos de inactividad. Nueva conversación deja de utilizar esos filtros al enviar el siguiente mensaje. Los mensajes mostrados en el chat permanecen en la página hasta reiniciarlo o salir de ella. No creamos un historial de mensajes en la base de datos del asistente; conservamos contadores diarios agregados de solicitudes y consumo estimado. Solicitamos a la API que no guarde la respuesta como objeto recuperable; OpenAI puede procesar y conservar información técnica conforme a sus condiciones del servicio de API.',
                ]],
                ['title' => 'Opiniones de la comunidad y novedades', 'paragraphs' => [
                    'Al abrir una ficha podemos invitarte a valorar SoloDiscos de una a cinco estrellas y dejar un comentario. Publicamos únicamente las opiniones revisadas, de forma anónima. No incluyas datos personales en el texto. Recordamos en este navegador que la invitación ya se mostró, se respondió o se rechazó mediante almacenamiento local y una cookie; si borras esos datos o usas otro navegador, podría aparecer nuevamente.',
                    'La suscripción a nuevos discos, descuentos y ofertas es opcional y está separada de la opinión. Solo pedimos el correo cuando marcas esa opción. Lo guardamos cifrado, junto con la fecha y versión de tu consentimiento, para gestionar las novedades de SoloDiscos. No publicamos el correo ni lo compartimos con terceros. La suscripción no implica crear una cuenta ni recibir comunicaciones de otras empresas.',
                    'Puedes cancelar la suscripción mediante el enlace de baja de los correos que enviemos o solicitar la baja y la eliminación de tus datos en contacto@solodiscos.cl. También puedes pedir la retirada de una opinión. Conservamos el correo mientras la suscripción esté activa; tras la baja dejamos de incluirlo en la lista de envíos y conservamos el registro de consentimiento y baja para respetar tu elección hasta que solicites su eliminación.',
                ]],
                ['title' => 'Cookies necesarias', 'items' => [
                    'Cookie de sesión: mantiene la continuidad de la navegación y los mensajes del sitio. Su duración es de hasta '.max(1,(int)env('SESSION_LIFETIME',120)).' minutos de inactividad y se renueva al continuar navegando.',
                    'Cookie de seguridad XSRF-TOKEN: ayuda a proteger los formularios contra envíos no autorizados.',
                    'Estas cookies se utilizan para funciones del sitio y no para mostrar publicidad personalizada.',
                ]],
                ['title' => 'Recordar tu navegación', 'paragraphs' => [
                    'Utilizamos almacenamiento de sesión del navegador para recordar la página del catálogo, los filtros y la posición de desplazamiento. Así puedes abrir un disco y regresar al punto donde estabas.',
                    'Este almacenamiento permanece en tu navegador durante la sesión de la pestaña. Puedes eliminarlo con las opciones de privacidad del navegador.',
                ]],
                ['title' => 'Estadísticas de uso', 'paragraphs' => [
                    'Medimos un navegador por día mediante una cookie propia que caduca al terminar el día en horario de Ciudad de México. No identifica a una persona ni permite reconocerla entre días. El control de repeticiones usa temporalmente una huella no reversible de la sesión y del día. Los totales diarios no guardan IP ni identificadores de usuarios. Usar otro navegador o borrar cookies puede producir otro registro.',
                    'Guardamos los textos enviados al buscador y sus filtros, agrupados por día, origen, término y cantidad de veces, incluyendo consultas sin resultados. No los vinculamos a cuentas ni a visitantes. No escribas datos personales en el buscador. No contamos las sugerencias del autocompletado ni las páginas siguientes y filtramos recargas de la misma consulta durante 30 segundos. Los informes están disponibles únicamente para la administración y se conservan como estadísticas para mejorar el catálogo.',
                    'Las páginas públicas incorporan Google Tag Manager para gestionar etiquetas de medición. Según las etiquetas publicadas, Google puede recibir información técnica de la navegación, las páginas visitadas y las interacciones; las etiquetas de Analytics pueden utilizar cookies propias para medir visitas. Puedes limitar esta medición mediante las opciones de privacidad, cookies y bloqueo de contenido de tu navegador.',
                    'Registramos contadores diarios de consultas de fichas y clics en enlaces de productos para conocer el interés por los discos y mejorar el comparador. Estos contadores no contienen nombres, correos, números de tarjetas ni perfiles individuales de compradores.',
                    'Para evitar repeticiones usamos identificadores temporales protegidos con hash en la caché, durante un máximo de 30 minutos. Las estadísticas se conservan como series históricas agregadas. No usamos estos contadores para publicidad personalizada.',
                    'Cuando sigues un enlace de producto registramos también la fecha y hora del clic, la publicación, la página de entrada, el dominio de referencia o campaña disponible y el tipo de dispositivo, navegador y sistema operativo. Guardamos la dirección IP cifrada para revisar tráfico y abusos; en los informes externos se muestra enmascarada. El detalle técnico se conserva durante 30 días y se elimina automáticamente mediante el proceso diario del servicio. Los totales agregados se conservan. No registramos parámetros completos de búsqueda ni las direcciones completas de referencia en este detalle.',
                    'Estimamos la ciudad, región y país de los clics mediante una base de geolocalización por IP alojada en nuestro servidor. No enviamos las IP a un proveedor externo para esta consulta ni pedimos la ubicación del dispositivo. La estimación puede corresponder a una red móvil, VPN o proveedor de internet; no identifica una dirección particular. Se conserva junto al detalle del clic durante el mismo plazo de 30 días.',
                    'Algunos enlaces incluyen etiquetas que identifican a SoloDiscos como origen de la visita. Las consultas y los clics registrados no acreditan por sí solos una compra.',
                ]],
                ['title' => 'Imágenes y enlaces externos', 'paragraphs' => [
                    'Las portadas y los logos pueden cargarse desde servidores externos. Para entregar una imagen, esos servidores reciben información técnica de la conexión, como la dirección IP y el navegador.',
                    'Al seguir un enlace externo sales de SoloDiscos. El sitio de destino aplica sus propias condiciones, cookies y política de privacidad. Revisa esa información antes de ingresar datos personales o realizar un pago.',
                ]],
                ['title' => 'Cuando nos contactas', 'paragraphs' => [
                    'El formulario de contacto solicita tu nombre, correo electrónico, motivo y mensaje. Usamos esos datos para atender tu consulta y responderte. El mensaje se envía a contacto@solodiscos.cl y no se publica en el catálogo.',
                    'Las consultas y sus respuestas se gestionan en el correo de contacto como parte de la conversación. No incluyas contraseñas, información bancaria ni números de tarjetas en tu mensaje.',
                ], 'contact'=>true],
                ['title' => 'Tus opciones de privacidad', 'paragraphs' => [
                    'Puedes bloquear o eliminar las cookies y el almacenamiento desde la configuración de tu navegador. Al hacerlo, algunas funciones, como los formularios o el regreso al catálogo, pueden dejar de recordar tu navegación.',
                    'Para consultar por el uso de tus datos o solicitar su acceso, rectificación o eliminación, utiliza el formulario de contacto y selecciona Privacidad y datos personales. Explica tu solicitud sin enviar claves ni información bancaria.',
                ], 'contact'=>true],
                ['title' => 'Responsable del sitio', 'paragraphs' => [
                    'SoloDiscos.com.mx es operado por Articulos Musicales Juan Fica Sepulveda EIRL, RUT 76.879.846-K. Las consultas relacionadas con esta política se reciben mediante el formulario de contacto, dirigido a contacto@solodiscos.cl.',
                ], 'contact'=>true],
            ],
        ],
        'seguridad' => [
            'title' => 'Seguridad de la información',
            'label' => 'Seguridad de la información',
            'intro' => 'Cómo protegemos la navegación en SoloDiscos y cómo comunicar un problema de seguridad.',
            'sections' => [
                ['title' => 'Protección del sitio', 'paragraphs' => [
                    'SoloDiscos.com.mx utiliza HTTPS para proteger la comunicación con el sitio. Los formularios incorporan protección frente a envíos no autorizados y límites de solicitudes para reducir abusos.',
                    'Las funciones privadas requieren autenticación y controles de acceso. Las medidas de protección reducen riesgos, pero no garantizan la ausencia de incidentes.',
                ]],
                ['title' => 'Compras y pagos', 'paragraphs' => [
                    'SoloDiscos no solicita ni almacena números de tarjetas, claves bancarias o credenciales de pago para comprar discos. La compra y el pago se realizan en el sitio del vendedor.',
                    'Comprueba el dominio y las condiciones del vendedor antes de pagar. Si detectas un enlace incorrecto o sospechoso en el comparador, comunícalo mediante el formulario de contacto.',
                ], 'contact'=>true],
                ['title' => 'Comunicar un problema de seguridad', 'paragraphs' => [
                    'Utiliza el formulario de contacto y selecciona Seguridad del sitio. Los mensajes se reciben en contacto@solodiscos.cl. Indica la página afectada, lo ocurrido y los pasos necesarios para reproducir el problema.',
                    'No envíes contraseñas, datos bancarios ni información de otras personas. Evita difundir detalles que permitan explotar el problema o realizar acciones que interrumpan el servicio.',
                    'Revisamos los reportes para determinar su alcance y aplicar las medidas que correspondan. Si necesitamos información adicional, te contactaremos al correo que indiques.',
                ], 'contact'=>true],
            ],
        ],
        'tiendas' => [
            'title' => 'Tiendas, contenidos y correcciones',
            'label' => 'Información para tiendas',
            'intro' => 'La información del comparador procede de publicaciones de las tiendas y puede requerir correcciones.',
            'sections' => [
                ['title' => 'Origen y atribución de la información', 'paragraphs' => [
                    'SoloDiscos consulta catálogos públicos para mostrar títulos, precios, formato, condición, imágenes y descripciones, junto con la tienda y el enlace de origen. La disponibilidad depende de lo que cada sitio permite identificar y del resultado de la última consulta.',
                ]],
                ['title' => 'Qué puede necesitar una revisión', 'items' => [
                    'Un precio, disponibilidad, enlace, nombre o logo incorrecto.',
                    'La agrupación de álbumes distintos o la clasificación de CD y vinilo.',
                    'Una condición de nuevo o usado que no corresponda a la publicación.',
                    'Información sobre incorporación o retiro de una tienda y asuntos relacionados con los derechos sobre los contenidos.',
                ]],
                ['title' => 'Correcciones desde el portal de tiendas', 'paragraphs' => [
                    'Las tiendas activas incorporadas a SoloDiscos pueden registrar una cuenta con un correo del dominio exacto de su sitio. Para acceder deben confirmar la recepción de un enlace de verificación. Un correo de un dominio parecido o un correo personal no habilita el acceso.',
                    'Desde el portal, cada tienda puede consultar su catálogo y sus estadísticas. Las solicitudes de corrección están disponibles para las tiendas asociadas al programa. Deben indicar el producto y el dato correcto; no modifican automáticamente las publicaciones. El administrador revisa y responde, y la tienda puede consultar el estado y la respuesta en su cuenta.',
                    'Para corregir precio o stock, la tienda debe actualizar la publicación de origen. SoloDiscos recogerá los cambios cuando vuelva a consultar el catálogo. El acceso al portal no permite editar otras tiendas ni alterar la posición calculada en el ranking.',
                ]],
                ['title' => 'Consultas y correcciones', 'paragraphs' => [
                    'Para consultas sobre incorporación, retiro, contenidos o datos de la cuenta, utiliza el formulario de contacto. Los mensajes se reciben en contacto@solodiscos.cl. Incluye el dominio de tu sitio y el enlace de la publicación si corresponde; no envíes datos de compradores ni contraseñas.',
                ], 'contact'=>true],
            ],
        ],
    ],
];

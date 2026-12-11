# SoloDiscos móvil

Aplicación Vue 3 + Vite + Capacitor para Android e iOS. La interfaz se incluye en el paquete instalado; consulta una API pública de Laravel, sin incrustar el portal administrativo ni claves de OpenAI.

## Funciones de esta versión

- Inicio, búsqueda por artista/álbum, formatos, condición, orden y paginación.
- Comparación de las tres tiendas más económicas, incluyendo empates, y opción de mostrar todas. Diferencias calculadas sobre el menor precio disponible.
- Catálogos por tienda, descuentos calculados desde el precio inicial registrado y enlaces al historial de precios del sitio.
- Favoritos (150) e historial reciente (30) guardados con Capacitor Preferences.
- Asistente virtual con el mismo servicio, corrección de nombres, aclaraciones y presupuesto de consultas del sitio. La conversación viaja cifrada por el servidor y no se guarda en preferencias locales.
- Apertura de ofertas en el navegador del sistema y medición mediante las rutas `/ir/{id}` existentes. Las consultas de fichas alimentan las estadísticas agregadas del portal.
- Resultados públicos recientes disponibles sin conexión con aviso; las fichas y el asistente requieren conexión. Nunca se presenta un precio guardado como disponibilidad actual confirmada.
- Navegación inferior, botón Atrás de Android, áreas seguras, animaciones con respeto a movimiento reducido y enlaces a privacidad, contacto y compras.

El Top 10 y los gráficos históricos abren el sitio. Las cuentas privadas de tiendas/administración, notificaciones de precios y sincronización de favoritos entre equipos no forman parte de esta versión.

## Requisitos y ejecución

Node **24 o posterior**; dependencias bloqueadas en `package-lock.json`.

```sh
cd mobile
npm ci
npm test
npm run build
npx cap sync
```

La API predeterminada es `https://solodiscos.com.mx/api/v1/mobile`. No se necesita cambiar ningún `.env` para producción. `VITE_API_BASE_URL` permite apuntar a otro servidor **durante la compilación**; nunca colocar secretos en variables Vite.

Para revisar en navegador con Laravel en `127.0.0.1:8000`, en PowerShell:

```powershell
$env:VITE_API_BASE_URL='/api/v1/mobile'
npm run dev
```

Vite redirige `/api` al servidor local. Para volver a generar un paquete de producción:

```powershell
Remove-Item Env:VITE_API_BASE_URL -ErrorAction SilentlyContinue
npm run build
npx cap sync
```

## Android

Identificador: `cl.solodiscos.app`. Android 8/API 26 o superior. SDK de compilación/destino 37, según la plantilla Capacitor 9 bloqueada en este proyecto. Instalar los componentes correspondientes con Android Studio y configurar `ANDROID_HOME` apuntando al SDK. Si existe `ANDROID_SDK_ROOT`, debe apuntar a la misma ruta.

```powershell
npm run build
npx cap sync android
cd android
.\gradlew.bat assembleDebug bundleRelease --no-daemon
```

- APK de prueba: `android/app/build/outputs/apk/debug/app-debug.apk`.
- AAB de publicación: `android/app/build/outputs/bundle/release/app-release.aab`.
- El APK de depuración usa la firma de desarrollo. El AAB de release debe firmarse con una clave de carga propia antes de enviarlo a Play Console. No se incluyen claves ni contraseñas de firma en Git.
- Incrementar `versionCode` y `versionName` para cada publicación. Completar ficha, clasificación, política de privacidad y formulario de seguridad de datos, y realizar pruebas en equipos reales antes de publicar.

No se solicitan permisos de ubicación, contactos, cámara ni almacenamiento compartido. El manifiesto bloquea tráfico HTTP y copias de respaldo de los datos locales.

## iPhone/iPad

El proyecto `ios/App/App.xcodeproj` se genera y sincroniza desde Windows, pero compilar, probar en simulador iOS y firmar requiere **Mac y Xcode compatible con Capacitor 9**. iOS mínimo 16.

```sh
npm ci
npm run build
npx cap sync ios
npm run ios
```

En Xcode: seleccionar equipo Apple Developer, configurar firma, revisar versión/identificador y ejecutar en simulador y dispositivo. El manifiesto `PrivacyInfo.xcprivacy` declara el uso de UserDefaults para las preferencias propias (CA92.1), conforme a la documentación del plugin. Esto no sustituye completar App Privacy en App Store Connect. No hay compilación ni firma iOS verificadas desde Windows.

Fuentes oficiales: [entorno Capacitor](https://capacitorjs.com/docs/getting-started/environment-setup), [Android](https://capacitorjs.com/docs/android), [iOS](https://capacitorjs.com/docs/ios), [privacidad de Preferences](https://capacitorjs.com/docs/apis/preferences).

## API y despliegue del servidor

**Desplegar primero Laravel**: una app instalada contra un servidor anterior recibirá 404 en la API.

```sh
cd ~/public_html/solodiscos.com.mx
git pull --ff-only origin main
cd app
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
```

Estos cambios no añaden migraciones ni modifican `.env`. Comprobar `https://solodiscos.com.mx/api/v1/mobile/config` y `/catalog` después del despliegue. El asistente requiere que la configuración existente del administrador esté habilitada; comparte el presupuesto de la web.

Rutas públicas:

| Método | Ruta bajo `/api/v1/mobile` | Uso |
| --- | --- | --- |
| GET | `/config` | Disponibilidad del asistente y enlaces |
| GET | `/catalog` | `q`, `format`, `condition`, `store_id`, `sort`, `page` |
| GET | `/albums/{id}/{cd\|vinyl}` | Ficha pública y precios actuales |
| GET | `/stores` | Tiendas activas y cantidades públicas |
| GET | `/discounts` | Bajadas vigentes con los mismos filtros |
| POST | `/chat` | `message`, `conversation`, `choice`, `reset` |

La API reutiliza stock, antigüedad, CLP y cuotas de visibilidad existentes. No permite operaciones privadas. CORS se limita a los orígenes nativos `https://localhost` y `capacitor://localhost`; no se envían cookies. Límites: 90 solicitudes/minuto por IP, 10/minuto para el chat, además del presupuesto existente del asistente. Un token diario aleatorio permite deduplicar consultas, sin identificador publicitario. El backend no confía en precios ni enlaces enviados por el teléfono.

Los iconos nativos provienen del logo existente. Para regenerarlos en Windows: `./scripts/generate-icons.ps1`.

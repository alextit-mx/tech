# Encargo R43b: abrir el punto de venta sin internet (service worker)

## Objetivo
Con R43 el punto de venta sigue funcionando sin internet solo si la pestaña ya estaba abierta. Ahora debe **abrir**
sin conexión: si se recarga la página o se reinicia la PC, `/admin/punto-de-venta` carga la última versión guardada y
trabaja con la instantánea y la bandeja de IndexedDB de R43. El resto del portal no cambia.

## Lee primero
- `sistema/docs/r43.md`, `sistema/docs/pos.md` (sección "Modo sin conexión")
- `resources/js/composables/useOfflinePos.ts`, `resources/js/pages/admin/PointOfSale.vue`, `resources/js/pos/offline.ts`
- `sistema/public/.htaccess` (encabezados de caché de R38), `tests/e2e/offline-pos.spec.ts`, `playwright.config.ts`
- El botón o acción de cerrar sesión del portal (`AppSidebar`/menú de usuario y `app/Http/Responses/LogoutResponse.php`)

## Cambios
1. **Service worker** `sistema/public/pos-sw.js` (JS plano, sin dependencias), registrado desde el punto de venta con
   `scope: '/admin/punto-de-venta'`, solo en contexto seguro y si el navegador lo soporta. Si el registro falla, el
   punto de venta sigue igual.
   - **Página del punto de venta** (navegación a `/admin/punto-de-venta` exacta, con o sin query): primero red, con
     límite de unos 4 s. Si responde 200 con HTML, guarda copia en la caché `pos-pages-v1`. Sin red o al agotar el
     tiempo, entrega la copia guardada. Si no hay copia, muestra una página mínima en español: "Abre el punto de venta
     una vez con internet para poder usarlo sin conexión". No guardes respuestas de redirección (p. ej. al login) ni
     de error.
   - **Recursos de la compilación** (`/build/assets/*`, con hash): caché primero, en `pos-assets-v1`. Cuando la copia
     guardada de la página cambia de versión de Inertia (o de los recursos que referencia), borra los recursos que ya
     no use, para que la caché no crezca sin límite.
   - Peticiones Inertia (`X-Inertia`), JSON, POST y cualquier otra ruta: siempre directo a la red, sin tocar.
   - `skipWaiting` + `clients.claim`; borra cachés de versiones anteriores al activarse.
2. **Al abrir desde la copia guardada:** la página carga con las props de la última vez (caja, usuario). El punto de
   venta debe arrancar en modo sin conexión (`offline = true` si la sonda a `/up` falla) usando la instantánea de
   IndexedDB. Muestra el aviso "Abierto sin internet con la información guardada el {fecha de la instantánea}". Al
   volver la conexión, sincroniza como en R43. Si al reconectar la sesión expiró, aplica el "Inicia sesión para subir
   N ventas pendientes" que ya existe.
3. **Cerrar sesión:** antes de salir, borra las cachés `pos-pages-*` y `pos-assets-*` desde la página (Cache API),
   sin tocar IndexedDB (la bandeja nunca se borra al cerrar sesión). Si falla, no bloquees el cierre de sesión.
4. **Encabezados:** en `public/.htaccess`, `pos-sw.js` con `Cache-Control: no-cache` (que no lo alcance la regla de
   caché larga de R38) y `Service-Worker-Allowed` no es necesario si el scope queda dentro de `/`. Documenta en
   `DEPLOY.md` que Cloudflare no debe cachear `pos-sw.js` (si la regla actual lo cachearía, indica cómo excluirlo).
5. **Documentación:** `sistema/docs/r43b.md` y en `docs/pos.md` → "Modo sin conexión": "Si se reinicia la PC o se
   recarga sin internet, abre el punto de venta como siempre; carga la última versión guardada. Requisito: haberlo
   abierto con internet en esa computadora al menos una vez después de cada actualización del sistema."

## Pruebas
- Playwright (Chromium, `tests/e2e/`): abrir el punto de venta con red, esperar que el service worker controle la
  página, cortar la red (`context.setOffline(true)`), **recargar** y ver que carga, buscar un producto de la
  instantánea, cobrar sin conexión con el agente simulado y ver el ticket provisional; reconectar y ver que la venta
  se sube una sola vez. Otra prueba: sin copia guardada, la página mínima en español.
- JS (vitest) para la lógica que se pueda separar del service worker (p. ej. qué peticiones se cachean y la poda).
- PHP: que `pos-sw.js` se sirva y que el punto de venta sigue cargando igual.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y las pruebas Playwright nuevas pasan.
- Reporta archivos creados y cambiados.

## No hagas
- No caches otras páginas del portal ni del sitio público. No guardes respuestas JSON con datos en la Cache API.
- No cambies la lógica de ventas, sincronización ni del servidor salvo lo indicado.
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

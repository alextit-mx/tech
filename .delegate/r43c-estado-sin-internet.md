# Encargo R43c: mostrar si el punto de venta está listo para trabajar sin internet

## Problema real
En producción el service worker de R43b se registra bien en un Chromium limpio, pero en la PC de la caja
(Chrome) no aparece ninguno en DevTools → Application → Service workers, y al recargar sin internet sale el error de
conexión del navegador. `registerPosWorker()` (`resources/js/pos/serviceWorker.ts`) traga cualquier error sin
avisar, y `POS_PREPARE` no confirma si la copia se guardó. El dueño no puede saber si su PC está preparada.

## Lee primero
- `resources/js/pos/serviceWorker.ts`, `public/pos-sw.js`, `resources/js/composables/useOfflinePos.ts`,
  `resources/js/pages/admin/PointOfSale.vue` (donde está el indicador de impresora), `docs/r43b.md`

## Cambios
1. **`registerPosWorker()` devuelve un estado** en vez de tragar errores: `listo` (con fecha de la copia),
   `preparando`, `no disponible` + motivo. Motivos en español: navegador sin soporte, conexión no segura, registro
   rechazado (incluye `error.name: error.message`), almacenamiento bloqueado, recurso que no se pudo guardar (URL).
   Registra también `console.warn('[POS sin internet]', error)`.
2. **`POS_PREPARE` responde por `MessageChannel`**: `{ ok: true, savedAt }` o `{ ok: false, reason }`. `savePage` debe
   propagar el motivo (p. ej. qué recurso falló o si la respuesta no era HTML 200). Si no responde en 20 s, estado
   `no disponible: la preparación no terminó`.
3. **Verificación real de "listo":** además de la respuesta del service worker, la página comprueba con la Cache API
   que existe la copia de `/admin/punto-de-venta` en `pos-pages-v1` y que hay instantánea del catálogo en IndexedDB.
   Solo entonces muestra "listo".
4. **Indicador** junto al de la impresora, mismo estilo:
   - "Sin internet: listo · copia del {dd/mm hh:mm}";
   - "Sin internet: preparando…";
   - "Sin internet: no disponible · {motivo}".
5. **Almacenamiento persistente:** al registrar, llama a `navigator.storage.persist()` si existe (sin bloquear) para
   que Chrome no borre la copia ni la bandeja por falta de espacio. Si devuelve `false`, no es error.
6. Documenta en `docs/pos.md` (Modo sin conexión) qué significa cada estado y qué revisar si dice "no disponible":
   no usar ventana de incógnito, no tener activado "Borrar cookies y datos de sitios al cerrar todas las ventanas"
   en Chrome (o agregar `techcomputer.com.mx` a "Sitios que siempre pueden usar cookies"), no recargar con
   Ctrl+Shift+R sin internet.

## Pruebas
- vitest: los estados y motivos de `registerPosWorker` con dobles de `navigator.serviceWorker`, Cache API y la
  respuesta del canal (ok, error, sin respuesta).
- Playwright existente: el indicador llega a "listo" antes de cortar la red.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y las pruebas Playwright siguen pasando.

## No hagas
- No cambies la lógica de ventas, sincronización ni del servidor. No corras `verify.sh migrate` ni `all`; no escribas
  en la base de desarrollo. No hagas commit. No edites `.delegate/`.

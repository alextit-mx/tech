# Encargo R43: punto de venta sin conexión (vender, cobrar e imprimir sin internet)

## Objetivo
Si se cae el internet del local con el punto de venta abierto, el vendedor sigue buscando productos, cobrando,
imprimiendo el ticket con el agente (`127.0.0.1:17891`, sigue funcionando sin internet) y abriendo el cajón.
Las ventas se guardan en la PC y se suben solas al volver la conexión, **sin perder ni duplicar ninguna**.
Esta ronda cubre la pestaña ya abierta; reabrir la página sin internet (service worker) será R43b: no lo hagas.

## Lee primero
- `sistema/AGENTS.md`, `sistema/docs/pos.md` (reglas del punto de venta y del agente)
- `app/Http/Controllers/Admin/SaleController.php`, `app/Services/SaleService.php`, `app/Http/Requests/Admin/SaleRequest.php`
- `app/Support/Escpos/Printer.php`, `app/Support/Escpos/TicketRenderer.php`, `app/Http/Controllers/Admin/TicketController.php`
- `resources/js/pages/admin/PointOfSale.vue`, `resources/js/pos/printer.ts`, `resources/js/composables/useTicketPrinting.ts`

## Decisiones del dueño
- Folio provisional `SC-AAMMDD-XXXX` (4 caracteres base32 sin ambiguos). Al sincronizar la venta recibe su folio normal
  `VTA-…`; el provisional se conserva y se puede buscar.
- Sin conexión el cliente es siempre "Público en general" (nombre/teléfono van en la nota).
- Todas las formas de pago permitidas (la terminal de tarjeta puede tener datos propios); muestra la nota "Cobra con la
  terminal antes de registrar".
- Requiere caja abierta (la que ya tenía cargada la página). Sin conexión NO se puede: abrir caja, corte, cancelar,
  facturar, convertir cotización, alta de clientes ni consultar ventas. El corte se bloquea mientras haya pendientes
  en esa PC, con el aviso "Sube las N ventas pendientes antes del corte".

## Cambios
1. **Migración** en `sales`: `client_uuid` (uuid, único, null), `offline_ref` (string, único, null), `offline_at`
   (timestamp, null).
2. **Idempotencia en línea:** el cobro normal también manda `client_uuid` (generado al iniciar cada venta). Si ya
   existe una venta con ese uuid, el servidor responde con esa venta en vez de crear otra. Así, si el cobro llegó al
   servidor pero se perdió la respuesta y luego se guarda sin conexión, no se duplica.
3. **Instantánea para trabajar sin conexión:** `GET /admin/punto-de-venta/catalogo` (mismos permisos que el punto de
   venta) devuelve JSON compacto: productos vendibles (los mismos que encuentra el buscador del punto de venta: id,
   sku, gtin, marca, modelo, descripción, precio, existencias, garantía), cliente "Público en general", ajustes del
   ticket (datos del negocio, pie, página de códigos) y el **logo ya rasterizado** a 1 bit para 384 y 576 puntos
   (reutiliza la lógica de `TicketRenderer`), con `generated_at`. El punto de venta la descarga al abrir y cada 15
   minutos con conexión, y la guarda en IndexedDB.
4. **Detección:** si el cobro falla por red (sin respuesta, error de red o tiempo agotado; no por validación 4xx), o
   `navigator.onLine` es falso, pregunta "Sin conexión. ¿Guardar la venta en esta computadora e imprimir ticket
   provisional?". Al confirmar se guarda en la bandeja local con el **mismo** `client_uuid`. Mientras haya sin
   conexión, el buscador usa la instantánea: código SKU/GTIN exacto más Enter agrega directo y el texto busca en
   marca, modelo y descripción.
5. **Bandeja local** (IndexedDB, por usuario): cada venta con `client_uuid`, `public_token` (40 caracteres aleatorios
   con `crypto.getRandomValues`), `offline_ref`, `offline_at`, `cash_session_id`, partidas, pagos, nota y estado
   (`pendiente`, `subiendo`, `con error` + mensaje). Una venta solo se borra cuando el servidor confirma.
   Banner fijo en el punto de venta: "Sin conexión · N ventas guardadas en esta computadora" / "Subiendo…" /
   "N ventas con error" y botón "Subir ahora". Prueba de reconexión cada 20 s a `/up` (o a una ruta ligera
   existente).
6. **Sincronización:** `POST /admin/ventas/sincronizar` con una o varias ventas.
   - Pasa por `SaleService` (mismas reglas de existencias, pagos, garantía), con `created_at = offline_at`
     (rechaza fechas a más de 5 min en el futuro o de hace más de 7 días).
   - Idempotente por `client_uuid`. Usa el `public_token` enviado si es único.
   - Solo el mismo usuario que vendió (o el dueño) puede subirla.
   - Si un producto ya no existe, guarda la partida como libre con los datos copiados. Nunca pierdas una venta por
     cambios del catálogo.
   - Si la caja ya está cerrada, asígnala a la caja abierta de ese usuario; si no tiene, a la cerrada con nota.
     Repórtalo en la respuesta.
   - Responde por cada uuid: folio final o error. Si la sesión expiró (401/419), conserva la bandeja y muestra
     "Inicia sesión para subir N ventas pendientes".
7. **Ticket sin conexión:** renderizador ESC/POS en TypeScript (`resources/js/pos/escpos.ts`) equivalente a
   `Printer.php` + `TicketRenderer::sale` (32/48 columnas, páginas de códigos 1252/850/858, logo de la instantánea,
   QR ráster a `/venta/{public_token}` con corrección M, pago, cambio, pie, corte y pulso de cajón si hubo efectivo).
   Para el QR usa una librería pequeña MIT sin dependencias (p. ej. `qrcode-generator`). El ticket muestra
   "Folio provisional SC-…" y "Venta registrada sin conexión: tu folio y garantía aparecen en el QR cuando se suba".
   Se envía con `agentAction('print', …)`. Si no hay agente, avisa "Sin internet ni agente no se puede imprimir:
   anota el folio provisional".
8. **Portal:** el listado y el detalle de ventas muestran "Registrada sin conexión · SC-…". La búsqueda por folio
   encuentra también el provisional.
9. **Documentación:** `sistema/docs/r43.md` y una sección "Modo sin conexión" en `sistema/docs/pos.md` para el dueño
   (qué funciona, qué no, cómo saber si hay pendientes, qué hacer si la sesión expiró).

## Pruebas
- PHP: sincronización (crea, idempotente, fecha, existencias, garantía, caja cerrada, producto borrado, otro usuario
  403, fecha inválida), cobro en línea con `client_uuid` repetido sin duplicar e instantánea (permisos y forma).
- JS: bandeja (no borra sin confirmación, reintenta y marca errores), búsqueda local, detección de error de red
  contra error de validación, y renderizador (encabezado, columnas 32/48, página de códigos, QR, corte, cajón).
  Si es viable, compara el texto del ticket contra un fixture generado con el renderizador PHP.
- Playwright (Chromium) con agente simulado: cobrar con la red cortada (`context.setOffline`), imprimir el ticket
  provisional, reconectar y ver que se sube una sola vez.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reporta archivos creados, cambiados y la migración nueva.

## No hagas
- No hagas service worker ni caché de páginas (es R43b).
- No corras `verify.sh migrate` ni `verify.sh all` (borran el catálogo); usa una base temporal para las pruebas.
- No escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.
- No cambies el comportamiento en línea más allá de `client_uuid`.

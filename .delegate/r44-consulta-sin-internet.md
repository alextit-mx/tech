# Encargo R44: consulta del portal sin internet + nombre "Panel de control"

## Objetivo
1. Además del punto de venta (R43/R43b/R43c, ya funciona sin internet), el personal puede **consultar** sin internet:
   productos, clientes, cotizaciones y ventas recientes. Solo lectura: sin conexión no se edita nada.
2. Debajo del logo del portal cambia "Portal del personal" por **"Panel de control"**
   (`resources/js/components/AppLogo.vue`).

## Lee primero
- `docs/r43.md`, `docs/r43b.md`, `docs/pos.md` (Modo sin conexión)
- `public/pos-sw.js`, `resources/js/pos/serviceWorker.ts`, `resources/js/pos/offline.ts`,
  `resources/js/composables/useOfflinePos.ts`, `resources/js/components/UserMenuContent.vue` (cierre de sesión)
- `resources/js/components/AppSidebar.vue`, el layout del portal, `routes/web.php`, `app/Http/Controllers/Admin/*`
  (permisos: `can:sell`, dueño/vendedor)

## Cambios
1. **Datos de consulta:** `GET /admin/consulta/datos` (personal autenticado; `Cache-Control: private, no-store`) devuelve
   JSON compacto con `generated_at` y:
   - **productos:** id, sku, marca, modelo, descripción, categoría, precio, existencias (`stock`, `stock_24h`),
     garantía, publicado sí/no. **Sin costos ni proveedor**, para ningún rol;
   - **clientes:** id, nombre, teléfono, correo, RFC;
   - **cotizaciones** de los últimos 90 días: folio, fecha, cliente, estado, total, vigencia y partidas
     (descripción, cantidad, precio, total);
   - **ventas** de los últimos 30 días: folio (y `offline_ref` si tiene), fecha, cliente, vendedor, estado, total,
     formas de pago y partidas.
   Respeta lo que cada rol ya puede ver en línea: si un rol no ve ventas o cotizaciones de otros, tampoco aquí.
2. **Guardado local:** IndexedDB por usuario, separado de la bandeja del punto de venta (otra base u otro almacén).
   Se descarga al abrir cualquier página del portal si la copia tiene más de 15 minutos, y cada 15 minutos mientras
   esté abierto, sin bloquear la interfaz ni repetir descargas en paralelo entre pestañas.
3. **Página `/admin/consulta`** (Inertia + Vue, componentes del portal, densa, tema claro/oscuro). Funciona
   **solo con los datos locales**, con o sin internet:
   - pestañas Productos, Clientes, Cotizaciones y Ventas, buscador instantáneo (sin acentos ni mayúsculas) y
     detalle de partidas al abrir una cotización o venta;
   - aviso "Datos guardados el {dd/mm hh:mm}"; sin internet, "Sin internet: solo consulta";
   - si no hay datos: "Abre el portal una vez con internet en esta computadora para poder consultar sin conexión".
   - Agrega "Consulta sin internet" al menú lateral para todo el personal.
4. **Service worker:** amplía el scope a `/admin/` (mismo `public/pos-sw.js`). Desregistra la registración anterior
   con scope `/admin/punto-de-venta` después de registrar la nueva, porque la más específica tendría prioridad.
   - Guarda la copia de `/admin/punto-de-venta` (solo si el usuario puede vender) y de `/admin/consulta`. Al podar
     recursos conserva la **unión** de los que usan ambas páginas.
   - Cualquier otra navegación bajo `/admin/`: red normal; si falla por red, entrega la copia de `/admin/consulta`.
     Las peticiones Inertia, JSON y POST siguen sin tocarse.
   - Registra desde el layout del portal (no solo desde el punto de venta), conservando el indicador de R43c.
5. **Navegación sin internet:** si una visita Inertia falla por red, haz una navegación completa a `/admin/consulta`
   (o al punto de venta si era el destino) para que la sirva el service worker. Conserva el bloqueo de navegación del
   punto de venta con ventas pendientes.
6. **Cerrar sesión:** además de lo de R43b, borra los datos de consulta de IndexedDB del usuario. **Nunca** borres
   la bandeja de ventas pendientes del punto de venta.
7. **Documentación:** `docs/r44.md` y una sección "Consulta sin internet" en `docs/pos.md` (qué se ve, qué no,
   antigüedad de los datos, que al cerrar sesión se borran).

## Pruebas
- PHP: `/admin/consulta/datos` (forma, sin costos, límites de 90/30 días, permisos por rol, invitado 401/redirect).
- vitest: búsqueda local sin acentos, frescura (no descarga si es reciente), borrado al cerrar sesión sin tocar la
  bandeja del punto de venta y poda con la unión de recursos.
- Playwright: con red abrir el portal; cortar la red; navegar a `/admin/productos` (o la ruta real de productos) y
  ver la consulta con datos; recargar el punto de venta sin red y que siga funcionando como en R43b.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y Playwright pasa.
- Reporta archivos creados y cambiados.

## No hagas
- No permitas editar nada sin conexión. No guardes costos ni datos de proveedores en el navegador.
- No cambies ventas, sincronización ni el punto de venta salvo lo indicado.
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

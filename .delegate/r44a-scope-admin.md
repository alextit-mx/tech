# Encargo R44a: el service worker también debe cubrir `/admin` (inicio del portal)

## Qué falla
`registerPosWorker()` (`resources/js/pos/serviceWorker.ts`) registra `pos-sw.js` con `scope: '/admin/'`. El inicio
del portal es `/admin` (sin diagonal final) y **no** queda dentro de ese scope, así que abrir el portal sin internet
desde `/admin` muestra el error del navegador en vez de la consulta. `requestKind` en `public/pos-sw.js` ya contempla
`/admin`, pero nunca le llega.

## Cambios
1. Registra con `scope: '/admin'` (sin diagonal). Comprueba que `navigator.serviceWorker` lo acepte (el script está en
   `/`, así que no hace falta `Service-Worker-Allowed`).
2. Al registrar, desregistra cualquier registración anterior de este origen cuyo scope sea `/admin/punto-de-venta`
   **o** `/admin/` (la de R44), para que no queden dos.
3. Actualiza las pruebas vitest de registro y la prueba Playwright: con red abrir el portal, cortar la red y navegar
   a `/admin` (sin diagonal) debe mostrar la consulta.
4. Ajusta `docs/r44.md` si menciona el scope.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y Playwright pasa.

## No hagas
- No cambies nada más. No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo.
  No hagas commit. No edites `.delegate/`.

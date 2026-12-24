# Encargo R44b: desregistrar de verdad la registración vieja del punto de venta

## Qué falla
En `resources/js/pos/serviceWorker.ts` el filtro de desregistro compara el `pathname` del scope contra
`['/admin/punto-de-venta/', '/admin/']`. La registración que ya existe en producción (R43b/R43c) se hizo con
`scope: '/admin/punto-de-venta'` **sin diagonal**, y `registration.scope` conserva exactamente eso
(comprobado en producción: `https://techcomputer.com.mx/admin/punto-de-venta`). No coincide, no se desregistra, y por
ser más específica sigue controlando el punto de venta.

## Cambios
1. Desregistra toda registración del origen cuyo scope, sin diagonal final, sea `/admin/punto-de-venta` o
   `/admin/` → es decir, normaliza quitando la diagonal final y compara contra `/admin/punto-de-venta`; y para la de
   R44 compara el pathname exacto `/admin/`. Nunca desregistres la nueva (`/admin`).
2. Prueba vitest con scopes reales: `https://x/admin/punto-de-venta`, `https://x/admin/punto-de-venta/`,
   `https://x/admin/` se desregistran; `https://x/admin` no.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.

## No hagas
- No cambies nada más. No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo.
  No hagas commit. No edites `.delegate/`.

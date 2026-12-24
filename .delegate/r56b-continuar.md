# Encargo R56b: terminar R56 (se cortó a la mitad por límite de uso)

La ronda R56 (`.delegate/r56-avisos-sonido-conexion.md`) se interrumpió por el límite de uso de Codex a mitad de la
refactorización de `PointOfSale.vue`, `useOfflinePos.ts` y `useTicketPrinting.ts`. Su registro está en
`.delegate/r56-avisos-sonido-conexion.log`.

## Qué hacer
1. Lee el encargo R56 completo: sigue siendo el alcance y el criterio de terminado.
2. Revisa lo que ya quedó hecho: `git diff` (lo de R56 está **sin stage**; lo anterior ya está en stage) y los archivos
   nuevos sin seguimiento (`components/portal/ConnectionIndicator.vue`, `components/portal/modal/AlertIcon.vue`,
   `AlertNotice.vue`, `composables/usePortalConnection.ts`, `resources/js/portal/`). Puede haber ediciones a medias
   (reemplazos por script que no se aplicaron completos): compila y corrige primero.
3. Termina lo que falte del R56 y cumple todo su "Terminado cuando", incluidos Playwright, capturas en
   `/tmp/r56/README.md`, tamaño del JS y `docs/r56.md`.

## No hagas
- Lo mismo que en R56: sin cambios en la lógica de ventas, sincronización ni folios; sin tocar el sitio público ni el
  armador; sin escribir en la base de desarrollo; sin commits.

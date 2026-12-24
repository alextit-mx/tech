Implementado el indicador junto al de impresora: “preparando”, “listo” con fecha verificada y “no disponible” con motivo. Incluye confirmación por MessageChannel, límite de 20 segundos y solicitud de almacenamiento persistente.

Archivos:
- Creados: `registration.test.ts` y `preparation.test.ts`.
- Modificados: `serviceWorker.ts`, `pos-sw.js`, `useOfflinePos.ts`, `PointOfSale.vue`, `offline-pos.spec.ts` y `docs/pos.md`.
- Borrados: ninguno.

Pasaron types, check, Pint, build, 139 pruebas JavaScript, 271 pruebas PHP y cuatro Playwright. La falla inicial de Icecat pasó al repetir la suite completa.

Pendiente: desplegar y comprobar la PC de caja. Sin commits ni cambios a la base de desarrollo.
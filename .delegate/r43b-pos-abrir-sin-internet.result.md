Implementado R43b: el punto de venta abre y recarga sin internet usando la copia guardada. Cerrar sesión limpia sus cachés y conserva IndexedDB.

Pasaron `types`, `check`, Pint, `build`, **271 pruebas PHP, 122 JS y 4 Chromium**.

Archivos creados:

- `public/pos-sw.js`
- `resources/js/pos/serviceWorker.ts`
- `resources/js/pos/serviceWorker.test.ts`
- `tests/Feature/OfflinePosShellTest.php`
- [docs/r43b.md](/home/tit/Projects/techcomputer/sistema/docs/r43b.md)

Archivos cambiados:

- `resources/js/composables/useOfflinePos.ts`
- `resources/js/pages/admin/PointOfSale.vue`
- `resources/js/components/UserMenuContent.vue`
- `public/.htaccess`
- `tests/e2e/offline-pos.spec.ts`
- `docs/pos.md`
- `DEPLOY.md`

Sin archivos borrados, commits ni escrituras en la base de desarrollo. Pendiente de despliegue: excluir `pos-sw.js` de Cloudflare y abrir el punto de venta con internet en cada computadora.
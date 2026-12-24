R43 implementado: ventas locales en IndexedDB, sincronización sin duplicados, búsqueda sin conexión, ticket ESC/POS y bloqueo de corte con pendientes.

- Pasan `types`, `check`, `build`, Pint, **268 pruebas PHP**, **114 JS** y **2 Chromium**.
- **19 archivos nuevos, 17 modificados, ninguno borrado**. Inventario completo en [docs/r43.md](/home/tit/Projects/techcomputer/sistema/docs/r43.md).
- Nueva [migración de ventas sin conexión](/home/tit/Projects/techcomputer/sistema/database/migrations/2026_11_11_000000_add_offline_fields_to_sales.php), pendiente de aplicar en el despliegue.
- Pendiente probar la impresora física. Sin commits ni service worker.

Incidente: las primeras pruebas escribieron sesiones y caché de autenticación en la BD de desarrollo. Corregí el aislamiento; no se modificaron catálogo ni ventas.
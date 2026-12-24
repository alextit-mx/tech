Implementado R16b: revisión de todos los armados, estado `listo` sin publicación automática, enlace “Publicar” al editor y motivos de problemas. Contador en caché por 10 minutos con invalidación al guardar o importar fichas.

Archivos modificados:

- `app/Support/{BuildReviewer,PendingSpecs}.php`
- `app/Console/Commands/{ReviewBuilds,ImportProducts,DeriveSpecs,EnrichIcecat}.php`
- `app/Http/Controllers/Admin/{AdminController,PendingSpecsController}.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `resources/js/pages/admin/PendingSpecs.vue`
- `tests/Feature/PendingSpecsTest.php`

Sin archivos creados ni borrados.

Pasaron `verify.sh types`, `check`, `test` y `build`, además de Pint: **118 pruebas PHP y 34 JavaScript**.

Sin pendientes. No ejecuté cargas ni migraciones sobre desarrollo y no hice commits.
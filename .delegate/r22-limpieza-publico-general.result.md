R22 terminado.

Archivos creados:
- `app/Console/Commands/DeleteTestQuotes.php`
- `app/Console/Commands/EnsureGeneralPublicCustomer.php`
- `tests/Feature/ProductionCleanupTest.php`

Modificados: `herramientas/empaquetar.sh` y `sistema/DEPLOY.md`. Ningún archivo borrado.

Verificaciones: `types`, `check`, `test` y `build` pasaron; 188 pruebas PHP y 40 JavaScript. Pint completo y comprobación explícita de los archivos nuevos correctos.

La simulación local conservó **6 cotizaciones y 43 partidas**. Confirmé también que SQLite y el ZIP de datos permanecieron idénticos.

ZIP regenerado: [app-20261105.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261105.zip), **16.43 MiB**, íntegro y con permisos comprobados.

Pendiente únicamente ejecutar la limpieza en producción siguiendo `DEPLOY.md`. No hice commits.
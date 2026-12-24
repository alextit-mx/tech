R21 terminado. Los paquetes están comprobados y excluidos de Git:

- [app-20261105.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261105.zip): **16.42 MiB**, sin `.env`, SQLite, tests, fotos ni caché Icecat.
- [datos-20261105.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/datos-20261105.zip): **227.48 MiB**, con respaldo íntegro, **1,962 fotos** y **1,745 archivos de Icecat**, comparados contra sus originales.

MySQL 8 pasó las migraciones y la importación: **21 tablas con conteos, IDs y valores iguales**. No hubo que ajustar migraciones. El contenedor temporal fue eliminado.

Pasaron `types`, `check`, `test`, `build` y Pint: **178 pruebas PHP y 40 JavaScript**. SQLite y `vendor` locales permanecen intactos.

En esta continuación cambié `empaquetar.sh` y `DEPLOY.md`; creé `herramientas/.gitignore`. Sin archivos borrados ni commits. [Reporte con inventario completo y comprobaciones](/home/tit/Projects/techcomputer/herramientas/paquetes/VERIFICACION-R21b.md).

Pendiente para el dueño: correr la migración de banners en desarrollo y realizar el despliegue siguiendo `DEPLOY.md`, conservando el mismo `APP_KEY`; configurar Cron y eliminar los respaldos de traslado del servidor.
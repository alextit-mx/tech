R21d terminado.

Archivos modificados:

- [empaquetar.sh](/home/tit/Projects/techcomputer/herramientas/empaquetar.sh): permisos 755/644, base de traslado 600 y comprobación obligatoria de entradas.
- [bootstrap/app.php](/home/tit/Projects/techcomputer/sistema/bootstrap/app.php): ruta configurable, respaldo con marcador y fallback a `public/`.
- [DeploymentPublicPathTest.php](/home/tit/Projects/techcomputer/sistema/tests/Feature/DeploymentPublicPathTest.php): cinco escenarios.
- [DEPLOY.md](/home/tit/Projects/techcomputer/sistema/DEPLOY.md): `CARPETA_PUBLICA`, permisos, limpieza de página temporal, HTTPS y actualizaciones.
- [.gitignore](/home/tit/Projects/techcomputer/sistema/.gitignore): excluye el archivo de ruta local.

Pasaron `verify.sh types`, `check`, `test` y `build`: **183 pruebas PHP y 40 JS**. Pint pasó sobre los PHP modificados; `--dirty` no funciona sin Git dentro del contenedor.

Regenerados en `herramientas/paquetes/`: `app-20261105.zip` y `datos-20261105.zip`. Ambos pasaron integridad y permisos, sin `.env`.

Base de desarrollo con hash idéntico; diseño intacto y sin commits. Pendiente únicamente aplicar la actualización en el hosting según la guía.
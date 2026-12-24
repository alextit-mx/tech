Implementado: la opción B ya no requiere editar PHP en el servidor.

Archivos creados o modificados:

- `deploy/public_html/index.php`
- `deploy/public_html/.techcomputer-public`
- `bootstrap/app.php`
- `tests/Feature/DeploymentPublicPathTest.php`
- `DEPLOY.md`
- `herramientas/empaquetar.sh`

Verificación: `types`, `check`, `test` y `build` pasaron; Pint correcto. Pasaron 180 pruebas PHP y 40 JavaScript. La simulación confirmó `public_path()` y `uploads` en `/tmp/hosting/public_html`, y que la actualización conserva las fotos. La base de desarrollo quedó intacta.

Paquetes regenerados en `herramientas/paquetes/`:

- `app-20261105.zip`
- `datos-20261105.zip`

Sin archivos borrados del proyecto, sin commits y sin pendientes.
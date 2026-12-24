# Encargo R21c: opción B de DEPLOY.md sin editar código en el servidor

## Contexto
El hosting del dueño es compartido. El dominio sirve desde `~/public_html` y la app va en `~/techcomputer`
(hermana de `public_html`). Hoy la opción B de `sistema/DEPLOY.md` pide editar a mano `public_html/index.php` y
`bootstrap/app.php` en el servidor, y repetirlo en cada actualización. Hay que quitar ese paso manual.

## Cambios
1. **Archivo listo para la raíz pública:** `sistema/deploy/public_html/index.php`. Es el `index.php` de Laravel con
   las rutas de mantenimiento, autoload y arranque apuntando a `__DIR__.'/../techcomputer/...'`, y
   `$app->usePublicPath(__DIR__)`. El nombre de la carpeta `techcomputer` va en una constante al inicio del archivo,
   fácil de cambiar.
2. **Detección automática del public path también para CLI y Cron:**
   - en `bootstrap/app.php`, si existe el archivo marcador `../public_html/.techcomputer-public` (hermano de la
     carpeta de la app), usa `usePublicPath` hacia ese `public_html`;
   - si no existe, usa `public/` como hoy;
   - el empaque incluye el marcador dentro de `deploy/public_html/`;
   - no debe afectar a desarrollo ni a las pruebas;
   - agrega una prueba que simule las dos situaciones.
3. **`herramientas/empaquetar.sh`:** el zip de la app lleva `deploy/public_html/` con `index.php` y el marcador.
   **Regenera los dos paquetes** con el código final.
4. **`DEPLOY.md`, opción B** reescrita en pasos simples:
   1. respaldar el `public_html` actual;
   2. copiar el contenido de `~/techcomputer/public/` a `~/public_html/`, incluidos `.htaccess` y `uploads/`;
   3. copiar encima `~/techcomputer/deploy/public_html/index.php` y `.techcomputer-public`;
   4. comprobar los permisos de `~/public_html/uploads`.
   - Explica en una línea que así las fotos nuevas, incluidas las de Icecat por Cron, se guardan en
     `public_html/uploads`.
   - Para actualizaciones: al subir un `app.zip` nuevo, copiar solo `public/build/`, `index.php` y lo estático,
     **sin borrar `public_html/uploads`**. Da el comando exacto con `rsync` o `cp`, que excluya `uploads`.
5. **Comprobación local:** simula la estructura en `/tmp` (`/tmp/hosting/techcomputer` y `/tmp/hosting/public_html`)
   y corre `php artisan about` o un comando que imprima `public_path()`, para confirmar que apunta a
   `public_html`. No dejes nada de eso en el repo.

## IMPORTANTE
- No toques el diseño ni la base de desarrollo (sin migraciones ni comandos `catalogo:*` o `equipos:*`).
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Los paquetes están regenerados.
- Reportas los archivos cambiados y los nombres de los zip nuevos.

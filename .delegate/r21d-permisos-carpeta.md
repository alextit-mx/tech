# Encargo R21d: correcciones de la primera subida real al hosting

## Qué pasó en producción
1. **Estilos con 403.** Los archivos del zip quedaron con permisos privados (los zip tienen `-rw-------` y sus
   entradas también salieron restrictivas). Apache respondió **403 Forbidden** a `/build/assets/*.css`, y la
   página cargó sin estilos. El dueño lo corrigió a mano con `chmod 755`/`644`.
2. **La carpeta pública del hosting no es `public_html`, es `~/techcomputer.com.mx`.** El marcador de
   `bootstrap/app.php` solo busca `../public_html/.techcomputer-public`. Por eso Artisan y Cron usaban
   `~/techcomputer/public`, y las fotos nuevas de Icecat no las vería el sitio. Se parchó a mano con `sed`.
3. **HTTPS.** Con `APP_URL` en `http://`, los assets se piden por http. Hay que documentar `https://` y "Forzar
   redirección HTTPS" en cPanel.

## Cambios
1. **Permisos en `herramientas/empaquetar.sh`:**
   - las entradas de los zip deben quedar con carpetas 755 y archivos 644 (por ejemplo, `umask 022`, normalizar
     permisos en la copia temporal antes de comprimir o usar los atributos de `zipfile`);
   - el `.env` nunca va;
   - agrega una comprobación que lea los zip y falle si hay entradas sin lectura para "otros" (excepto la base de
     traslado, que puede ir en 600).
2. **Carpeta pública configurable, sin editar código en el servidor:**
   - `bootstrap/app.php` busca primero un archivo `../.techcomputer-public-path` (en la carpeta de la app, que no
     viene en el zip), con la ruta absoluta o relativa de la carpeta pública;
   - si no existe, busca el marcador en `../public_html/` como hoy;
   - si tampoco, usa `public/`;
   - documenta en DEPLOY.md cómo crearlo:
     `echo "$HOME/techcomputer.com.mx" > ~/techcomputer/.techcomputer-public-path`;
   - el parche manual con `sed` que ya existe en el servidor debe seguir funcionando: si la actualización
     sobrescribe `bootstrap/app.php`, el archivo de ruta toma su lugar;
   - agrega una prueba de las tres situaciones.
3. **`DEPLOY.md`:**
   - todos los ejemplos usan `CARPETA_PUBLICA` (por ejemplo `~/techcomputer.com.mx` o `~/public_html`) en lugar de
     fijar `public_html`;
   - agrega el paso de **borrar `index.html` y `assets/` de la página temporal** tras el respaldo, o seguiría
     apareciendo la página vieja;
   - agrega el bloque de permisos (`find … -type d -exec chmod 755`, `-type f -exec chmod 644`, `.env` 600);
   - agrega HTTPS: `APP_URL=https://…` y "Forzar redirección HTTPS" en cPanel → Dominios.
   - En "Actualizaciones posteriores", los comandos de copia usan `CARPETA_PUBLICA` y no tocan `uploads`.
4. **Regenera los paquetes** y comprueba los permisos de sus entradas.

## IMPORTANTE
- No toques el diseño ni la base de desarrollo (sin migraciones ni comandos `catalogo:*` o `equipos:*`).
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Los zip regenerados pasan la comprobación de permisos.
- Reportas los archivos cambiados.

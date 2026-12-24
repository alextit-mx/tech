# Encargo R21: subir al hosting conservando datos + Icecat automático en el servidor

## Objetivo
El dueño va a subir el sistema a su hosting cPanel (PHP 8.3, MySQL, **con Terminal/SSH**, sin Node). Debe
conservar **todo**: usuarios, productos, fotos, fichas, clientes, cotizaciones, órdenes, garantías, pólizas,
banners, equipos armados, configuración y logotipos. En el servidor, Icecat debe procesar más productos solo,
con Cron.

Hoy los datos están en SQLite (`database/database.sqlite`, 3.3 MB). Las fotos están en `public/uploads`
(1,962 archivos, 229 MB) y la caché de Icecat en `storage/app/icecat` (21 MB). Lee `sistema/DEPLOY.md`: hoy
describe una instalación desde cero.

## Lee primero
- `sistema/AGENTS.md`, `sistema/DEPLOY.md`, `config/filesystems.php` (discos usados) y `config/database.php`.
- `app/Console/Commands/EnrichIcecat.php`, `app/Support/Hardware/Icecat.php`, `routes/console.php` y
  `bootstrap/app.php`.
- Todas las migraciones, porque **nunca se han corrido en MySQL**.

## 1. Comando `datos:migrar-mysql`
`php artisan datos:migrar-mysql {origen=storage/app/migracion/database.sqlite} {--simular} {--forzar}`
- **Conexiones:** el destino es la conexión por defecto (MySQL en producción). El origen es una conexión SQLite
  temporal que apunta al archivo.
- **Antes de copiar:** comprueba que las migraciones del destino coincidan con las del origen (tabla
  `migrations`). Si no coinciden, aborta y pide correr `php artisan migrate --force`. Si el destino ya tiene
  datos, aborta salvo con `--forzar`, que vacía las tablas destino.
- **Qué copia:** todas las tablas, con los **mismos IDs**. Excluye `migrations`, `cache`, `cache_locks`,
  `sessions`, `jobs`, `job_batches` y `failed_jobs`.
- **Cómo copia:** desactiva las llaves foráneas durante la copia, inserta en lotes de 500, respeta JSON, booleanos
  y fechas, y al final reactiva las llaves.
- **Al final:** tabla de conteos origen contra destino por tabla. Falla si alguno no coincide.
- `--simular` solo muestra qué copiaría.
- **Pruebas:** de SQLite a SQLite en memoria, con datos de ejemplo de varias tablas, IDs y JSON.
- **Prueba real en MySQL (obligatoria):**
  - levanta un contenedor `mysql:8.0` con Docker, que funciona desde `bin/php`;
  - corre ahí **todas las migraciones** y corrige las que fallen en MySQL: índices sobre textos largos, `json`,
    valores por defecto en `text`, `->change()`, etc.;
  - luego copia **una copia** de la base de desarrollo, nunca la original;
  - reporta los conteos;
  - borra el contenedor al terminar.

## 2. Llaves y datos cifrados
- Revisa qué columnas usan `encrypted` o `Crypt`: 2FA, tokens, etc.
- Documenta en DEPLOY.md que el `.env` de producción debe usar **el mismo `APP_KEY` que el `.env` local**, para
  que esos datos sigan legibles. Nunca lo escribas en ningún archivo del repo.

## 3. Script de empaque `herramientas/empaquetar.sh`
- Genera dos zip en `paquetes/` de la raíz (agrégalo a `.gitignore`).
- **`app-AAAAMMDD.zip`** con la aplicación lista:
  - `npm run build` en el proyecto;
  - copia `sistema/` a una carpeta temporal y corre ahí `composer install --no-dev --optimize-autoloader`, para
    **no romper el entorno local**;
  - excluye `.env`, `node_modules`, `tests`, `database/*.sqlite`, `storage/logs/*`, `storage/framework/*/*`,
    `.taste-skill`, `.playwright-cli`, `public/uploads` y `storage/app/icecat*`.
- **`datos-AAAAMMDD.zip`** con los datos:
  - una copia consistente de la base (`VACUUM INTO` o la API de respaldo de SQLite, sin detener nada);
  - `public/uploads`;
  - `storage/app/icecat` sin `icecat-muestras`;
  - cualquier otro disco con archivos subidos que encuentres (fotos de órdenes de servicio, etc.).
- Imprime el tamaño de cada zip y la lista de comprobaciones.

## 4. Icecat automático con Cron
- Agrega `--pendientes` a `catalogo:icecat`:
  - procesa solo productos que aún no se han consultado, o cuya consulta negativa ya venció (30 días);
  - prioriza los que tienen existencias y "Ficha pendiente" o no tienen foto;
  - para por tiempo con `--max-segundos` (por defecto 240), para respetar los límites del hosting compartido;
  - deja una pausa de unos 1 s entre peticiones.
- **Programación** en `routes/console.php`:
  - `catalogo:icecat --pendientes --imagenes --limit=25` cada 15 minutos, `withoutOverlapping`;
  - `equipos:revisar` cada hora;
  - `equipos:sugeridos` y `catalogo:indexar` cada noche;
  - todo con salida a `storage/logs/cron.log`.
- **Registro de cada corrida de Icecat** en un ajuste (`icecat_last_run`): fecha, procesados, encontrados, campos y
  fotos. Muéstralo en Admin → Fichas pendientes como una línea discreta ("Icecat: última corrida hace 12 min,
  25 revisados, 4 encontrados, 9 fotos").
- La línea de Cron para cPanel va en DEPLOY.md, con la ruta típica de PHP 8.3 en cPanel (`/usr/local/bin/php` o
  `ea-php83`) y cómo verificarla.

## 5. `DEPLOY.md`: sección nueva "Primera subida con tus datos (SSH)"
Pasos exactos, en orden:
1. En la PC: `bash herramientas/empaquetar.sh`.
2. Subir los dos zip (cPanel o `scp`) y descomprimirlos en `~/techcomputer`.
3. Crear la base MySQL y su usuario.
4. Crear el `.env`, con `ICECAT_USERNAME` y el mismo `APP_KEY`.
5. `php artisan migrate --force` (**sin `--seed`**).
6. `php artisan datos:migrar-mysql storage/app/migracion/database.sqlite`.
7. Permisos; raíz del dominio en `public/` (opción A) o `public_html` (opción B, con las fotos en
   `public_html/uploads`).
8. `php artisan optimize`.
9. Cron.
10. Lista de revisión.
11. **Borrar del servidor** la copia SQLite y `datos.zip` al terminar.

Incluye también la sección de actualizaciones: solo `app.zip` + `migrate --force` + `optimize`, sin tocar
`public/uploads` ni `storage/app/icecat`.

## 6. Banners: texto encima opcional
- Hay banners que ya traen su texto dentro de la imagen, y el título que se pone encima en el hero de la tienda lo
  duplica.
- Agrega `banners.show_text` (booleano, por defecto `false`), con migración (no la corras en desarrollo).
- En Admin → Banners, una casilla "Mostrar texto encima del banner".
- En el hero de la tienda, el título y el texto solo se muestran si está activa. El botón se muestra siempre que
  haya enlace.

## IMPORTANTE
- No ejecutes migraciones, seeders ni `verify.sh migrate`/`all` sobre `database/database.sqlite`. Para MySQL usa
  el contenedor temporal y una copia de la base.
- No ejecutes `catalogo:*` ni `equipos:*` sin `--simular` sobre la base de desarrollo.
- Nada de secretos en el repo: ni `APP_KEY`, ni contraseñas, ni `ICECAT_USERNAME` real.
- No toques el diseño del sitio ni `index.html`/`assets`/`sitio` de la raíz.
- No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- La prueba en MySQL 8 real pasa: migraciones y copia con conteos iguales.
- `herramientas/empaquetar.sh` genera los dos zip, y después el entorno local sigue funcionando (tests verdes).
- Reportas los tamaños, los archivos que cambiaste y cualquier migración corregida para MySQL.

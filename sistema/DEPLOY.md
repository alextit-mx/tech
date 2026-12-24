# Subir Tech Computer al hosting cPanel

La aplicación usa PHP 8.3 y MySQL 8 (también admite MariaDB 10.6+). Node se usa solamente en la PC para compilar. Este procedimiento requiere Terminal de cPanel o SSH.

Requiere extensiones PHP `pdo_mysql`, `pdo_sqlite` (solo para importar el respaldo), `mbstring`, `gd` con WebP, `intl`, `zip`, `bcmath`, `fileinfo` y `openssl`; SSL activo en el dominio. No usa colas externas ni `storage:link`.

## Primera subida con tus datos (SSH)

### 1. En la PC: crear los dos paquetes

Desde la raíz del proyecto, en WSL, con Docker y Node disponibles:

```bash
cd ~/Projects/techcomputer
bash herramientas/empaquetar.sh
```

Genera `herramientas/paquetes/app-AAAAMMDD.zip` y `herramientas/paquetes/datos-AAAAMMDD.zip`. El script compila el front y ejecuta `composer install --no-dev --optimize-autoloader` en una carpeta temporal: conserva las dependencias de desarrollo locales. Usa la API de respaldo de SQLite, sin detener la aplicación. Actualiza **solo el esquema de esa copia** con las migraciones nuevas (incluida `banners.show_text`, inicialmente desactivada), para que su tabla `migrations` coincida con la instalación del servidor. La base original no se migra ni se siembra.

El paquete de aplicación incluye `vendor/` y `public/build/`, sin `.env`, bases, fotos ni caché de Icecat. El de datos incluye:

- `storage/app/migracion/database.sqlite`, con usuarios, contraseñas, configuración, clientes, cotizaciones, órdenes, garantías, pólizas, banners, equipos armados y sus relaciones.
- `public/uploads/`: fotos de productos, banners, armados y logotipos. Actualmente todos los adjuntos de la aplicación usan este disco; las órdenes de servicio no tienen un disco independiente.
- `storage/app/icecat/`, sin `icecat-muestras`.
- `storage/app/private/` y `storage/app/public/`, por si contienen archivos de los otros discos locales configurados.

Los ZIP contienen datos privados: guárdalos fuera de directorios públicos. Revisa los tamaños y las comprobaciones que imprime el script. No incluyen secretos del `.env`; transfiérelos por separado. En entornos con restricciones de escritura se puede definir `PACKAGE_OUTPUT_DIR=/ruta/permitida` (por defecto es `herramientas/paquetes/`, excluido por `herramientas/.gitignore`). Las entradas de los ZIP llevan carpetas 755 y archivos 644, excepto la base de traslado (600); los archivos ZIP quedan en 644. El script falla si encuentra entradas sin lectura para otros (salvo esa base) o permisos distintos. El script comprueba la integridad de ambos ZIP y compara el contenido de cada adjunto y archivo de caché con su original.

### 2. Subir y descomprimir

Identifica en cPanel → Dominios la raíz del documento y define `CARPETA_PUBLICA` con su ruta real (por ejemplo `~/techcomputer.com.mx` o `~/public_html`). En cada sesión de Terminal del servidor, define esta variable antes de usar los comandos:

```bash
CARPETA_PUBLICA="$HOME/techcomputer.com.mx"
```

Crea `~/techcomputer` **fuera de `CARPETA_PUBLICA`**. Sube ambos ZIP con el Administrador de archivos de cPanel o por SCP. Sustituye la fecha y el usuario en todos los ejemplos:

```bash
scp herramientas/paquetes/app-AAAAMMDD.zip herramientas/paquetes/datos-AAAAMMDD.zip USUARIO@SERVIDOR:~/techcomputer/
ssh USUARIO@SERVIDOR
cd ~/techcomputer
unzip -o app-AAAAMMDD.zip
unzip -o datos-AAAAMMDD.zip
```

Ambos paquetes contienen rutas relativas a `~/techcomputer`; no crean otra carpeta `sistema/` dentro. No descomprimas los datos en la raíz pública.

### 3. Crear MySQL

En cPanel → Bases de datos MySQL, crea una base vacía y un usuario con todos los permisos sobre ella. Conserva los nombres completos, incluido el prefijo de cPanel. No ejecutes seeders: los usuarios y ajustes existentes vienen del respaldo.

### 4. Crear `.env` y conservar la clave

```bash
cd ~/techcomputer
cp .env.example .env
chmod 600 .env
```

Edita `.env` desde cPanel o un editor de Terminal. Configura al menos estos valores (los marcadores se reemplazan con tus datos privados):

```dotenv
APP_NAME="Tech Computer"
APP_ENV=production
APP_DEBUG=false
APP_KEY=<MISMA_CLAVE_DEL_ENV_LOCAL>
APP_URL=https://techcomputer.com.mx
APP_LOCALE=es
APP_TIMEZONE=America/Mexico_City
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=<BASE_CPANEL>
DB_USERNAME=<USUARIO_CPANEL>
DB_PASSWORD=<CONTRASEÑA_PRIVADA>
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
ICECAT_USERNAME=<CUENTA_OPEN_ICECAT>
MAIL_MAILER=smtp
MAIL_HOST=<SERVIDOR_SMTP>
MAIL_PORT=587
MAIL_USERNAME=<USUARIO_SMTP>
MAIL_PASSWORD=<CONTRASEÑA_SMTP>
MAIL_FROM_ADDRESS=<CORREO_DEL_NEGOCIO>
MAIL_FROM_NAME="Tech Computer"
```

Usa siempre `https://` en `APP_URL` para generar assets y enlaces seguros. En cPanel → Dominios activa **«Forzar redirección HTTPS»** para el dominio, con su certificado SSL activo.

**`APP_KEY` debe ser exactamente la misma que en el `.env` local. No ejecutes `key:generate`.** Fortify cifra `users.two_factor_secret` y `users.two_factor_recovery_codes` con esa clave; otra clave impediría leer la configuración 2FA y los códigos de recuperación. La copia conserva el texto cifrado literalmente, sin descifrarlo. La revisión del código no encontró otros casts `encrypted` ni usos propios de `Crypt`; las contraseñas están hasheadas y los tokens de cotización y recuperación se copian sin cambios. Las sesiones se excluyen, así que tendrás que iniciar sesión otra vez. Nunca escribas la clave, credenciales ni la cuenta real de Icecat en el repositorio.

### 5. Crear el esquema, sin sembrar

Primero verifica qué PHP usa la Terminal:

```bash
command -v php
php -v
/usr/local/bin/php -v
/opt/cpanel/ea-php83/root/usr/bin/php -v
```

Usa la ruta que exista y muestre **PHP 8.3**, tanto en los comandos como en Cron. Los ejemplos siguientes usan `/usr/local/bin/php`; algunos proveedores ofrecen `ea-php83` o `/opt/cpanel/ea-php83/root/usr/bin/php`.

```bash
cd ~/techcomputer
/usr/local/bin/php artisan migrate --force
```

**Sin `--seed` ni `migrate:fresh`.** Si ya había una instalación, respáldala antes y usa una base nueva para esta primera importación.

### 6. Importar todos los datos

```bash
/usr/local/bin/php artisan datos:migrar-mysql storage/app/migracion/database.sqlite --simular
/usr/local/bin/php artisan datos:migrar-mysql storage/app/migracion/database.sqlite
```

El destino es la conexión por defecto del `.env`. Se verifica que las migraciones, tablas y columnas coincidan. Se copian IDs, JSON, booleanos, fechas, registros eliminados lógicamente y cifrados en lotes de 500, sin eventos de modelos. Se excluyen `migrations`, `cache`, `cache_locks`, `sessions`, `jobs`, `job_batches` y `failed_jobs`.

Debe terminar con **todos los conteos iguales**. Si el destino tiene datos, aborta. `--forzar` reemplaza las tablas de negocio del destino; úsalo solamente para repetir deliberadamente la importación sobre esa base respaldada. Las escrituras son transaccionales y las llaves foráneas se reactivan al terminar, también ante errores.

Si las migraciones difieren, ejecuta `migrate --force` en el servidor y vuelve a generar los paquetes con el mismo código. No alteres manualmente la tabla `migrations` para saltarte la validación.

### 7. Permisos y raíz pública

**Opción A (recomendada si cPanel permite cambiarla):** cPanel → Dominios → raíz del documento: `/home/USUARIO/techcomputer/public`. Define `CARPETA_PUBLICA="$HOME/techcomputer/public"`.

**Opción B (raíz fija):** la aplicación queda en `~/techcomputer`, hermana de `CARPETA_PUBLICA`. Usa la ruta real del hosting; no necesitas editar PHP en el servidor.

1. Respalda la carpeta pública actual fuera de la raíz pública y después borra **solo `index.html` y `assets/` de la página temporal**. Si se conservan, puede seguir apareciendo la página vieja:

    ```bash
    cp -a "$CARPETA_PUBLICA" "$HOME/respaldo-publico-$(date +%Y%m%d-%H%M%S)"
    rm -f "$CARPETA_PUBLICA/index.html"
    rm -rf "$CARPETA_PUBLICA/assets"
    ```

2. Copia el contenido de `~/techcomputer/public/`, incluidos `.htaccess` y `uploads/` (solo en la primera subida):

    ```bash
    cp -a ~/techcomputer/public/. "$CARPETA_PUBLICA/"
    ```

3. Copia encima el índice preparado y el marcador (activa «Mostrar archivos ocultos» si usas el Administrador de archivos), y registra la ruta pública:

    ```bash
    cp ~/techcomputer/deploy/public_html/index.php "$CARPETA_PUBLICA/index.php"
    cp ~/techcomputer/deploy/public_html/.techcomputer-public "$CARPETA_PUBLICA/.techcomputer-public"
    echo "$CARPETA_PUBLICA" > ~/techcomputer/.techcomputer-public-path
    ```

    En el hosting actual el último comando equivale a:

    ```bash
    echo "$HOME/techcomputer.com.mx" > ~/techcomputer/.techcomputer-public-path
    ```

    El nombre `techcomputer` está definido en la constante `APP_DIRECTORY` al inicio del índice preparado; si tu carpeta tiene otro nombre, ajusta esa constante en la PC antes de subirlo. `deploy/public_html/` es el nombre del directorio de plantillas dentro del paquete; sirve para cualquier `CARPETA_PUBLICA`.

    `bootstrap/app.php` lee primero `~/techcomputer/.techcomputer-public-path`: acepta una ruta absoluta o relativa a `~/techcomputer` (por ejemplo `../techcomputer.com.mx`). Si el archivo no existe, busca el marcador en la carpeta hermana `public_html`; si tampoco existe, conserva `public/`. Esto aplica también a Artisan y Cron. El archivo de ruta no viene en el ZIP y se conserva al actualizar. Créalo **antes de sobrescribir el `bootstrap/app.php` parchado manualmente con `sed`**: sustituye ese parche sin volver a editar código en el servidor.

En ambas opciones, normaliza los permisos después de copiar y antes de optimizar:

```bash
cd ~/techcomputer
mkdir -p storage/framework/{cache/data,cache/locks,sessions,views} storage/logs bootstrap/cache "$CARPETA_PUBLICA/uploads"
find "$HOME/techcomputer" -type d -exec chmod 755 {} +
find "$HOME/techcomputer" -type f -exec chmod 644 {} +
find "$CARPETA_PUBLICA" -type d -exec chmod 755 {} +
find "$CARPETA_PUBLICA" -type f -exec chmod 644 {} +
chmod 600 .env
[ ! -f storage/app/migracion/database.sqlite ] || chmod 600 storage/app/migracion/database.sqlite
ls -ld "$CARPETA_PUBLICA/uploads"
```

Las carpetas quedan en 755 y los archivos en 644, con `.env` y la base de traslado en 600; nunca uses 777. `storage`, `bootstrap/cache` y `CARPETA_PUBLICA/uploads` deben ser escribibles por PHP; ajusta el grupo según el proveedor si hace falta. Así las fotos nuevas, incluidas las de Icecat por Cron, se guardan en `CARPETA_PUBLICA/uploads`.

### 8. Optimizar

```bash
cd ~/techcomputer
/usr/local/bin/php artisan optimize
```

Si cambias después `.env`, ejecuta `php artisan optimize:clear` y `php artisan optimize` usando el PHP correcto.

### 9. Activar Cron

En cPanel → Trabajos de Cron agrega **una sola entrada, cada minuto**:

```cron
* * * * * cd /home/USUARIO/techcomputer && /usr/local/bin/php artisan schedule:run >> /home/USUARIO/techcomputer/storage/logs/cron.log 2>&1
```

Sustituye el usuario y, si corresponde, usa `/opt/cpanel/ea-php83/root/usr/bin/php` en lugar de `/usr/local/bin/php`. Comprueba las extensiones con `RUTA_PHP -m` y verifica el calendario:

```bash
/usr/local/bin/php artisan schedule:list
```

El calendario usa `America/Mexico_City` y envía toda la salida a `storage/logs/cron.log`:

| Tarea                                                | Frecuencia                                |
| ---------------------------------------------------- | ----------------------------------------- |
| `catalogo:icecat --pendientes --imagenes --limit=25` | Cada 15 minutos, sin corridas simultáneas |
| `equipos:revisar`                                    | Cada hora                                 |
| `equipos:sugeridos`                                  | Diario a las 02:00                        |
| `catalogo:indexar`                                   | Diario a las 03:00                        |

Icecat omite consultas positivas ya guardadas y negativas de los últimos 30 días. Prioriza productos con existencias y ficha pendiente o sin foto; espera aproximadamente un segundo entre peticiones y limita cada corrida a 240 segundos (ajustable con `--max-segundos`). El presupuesto también limita las peticiones de fotos. Avanza sobre otros productos en las siguientes corridas. Requiere salida HTTPS hacia Icecat y sus servidores de imágenes.

Revisa `tail -n 80 storage/logs/cron.log` y Admin → Fichas pendientes: muestra fecha relativa, revisados, encontrados, campos y fotos de la última corrida. Para comprobar las credenciales manualmente, en **el servidor** puedes ejecutar:

```bash
/usr/local/bin/php artisan catalogo:icecat --pendientes --imagenes --limit=1 --max-segundos=60
```

No ejecutes `schedule:run` ni comandos de catálogo/equipos con escrituras sobre la base de desarrollo. Vigila el tamaño de `cron.log` y rótalo o descárgalo periódicamente.

### 10. Lista de revisión

- La importación terminó con todos los conteos iguales; no se ejecutaron seeders.
- El dueño y los vendedores pueden iniciar sesión; 2FA existente funciona y los permisos siguen vigentes.
- Productos, fotos, fichas, clientes, cotizaciones, órdenes, garantías, pólizas, banners, armados, configuración y logotipos conservan sus datos.
- `/`, `/tienda`, una ficha, `/arma-tu-pc`, `/carrito`, `/sitemap.xml` y `/robots.txt` responden con HTTPS.
- Se abre una cotización y su PDF; funcionan los logotipos de sitio y PDF. Prueba `/estado` y `/garantia` con registros conocidos.
- Sube una foto desde el portal y verifica su URL. En la opción B, comprueba que también las fotos nuevas de Icecat aparecen en `CARPETA_PUBLICA/uploads`.
- Los banners con texto incluido en la imagen no duplican el título; la casilla «Mostrar texto encima del banner» habilita el texto cuando se necesita y el enlace conserva su botón.
- `schedule:list` muestra las cuatro tareas, Cron escribe su registro y avanza la última corrida de Icecat.
- SMTP funciona con una recuperación de contraseña de prueba; `APP_DEBUG=false` y solo `CARPETA_PUBLICA` está expuesta al dominio.

### 11. Borrar el respaldo del servidor

Tras revisar los conteos y el funcionamiento, conserva un respaldo privado **fuera del servidor** y borra la base de traslado y el paquete de datos:

```bash
cd ~/techcomputer
rm storage/app/migracion/database.sqlite
rm datos-AAAAMMDD.zip
rm app-AAAAMMDD.zip
```

Si los renombraste `datos.zip` y `app.zip`, elimina esos nombres. Borra también cualquier copia dejada en el Administrador de archivos. No dejes bases SQLite ni ZIP con datos en `CARPETA_PUBLICA`.

## Actualizaciones posteriores

La base de producción pasa a ser la fuente de datos. Antes de actualizar respalda MySQL desde cPanel y descarga `CARPETA_PUBLICA/uploads`, `storage/app/private`, `storage/app/public` y `storage/app/icecat`; conserva el `.env` de forma privada. Vuelve a definir `CARPETA_PUBLICA` con la ruta real en la Terminal del servidor. Si aún usas el parche manual de `bootstrap/app.php`, crea primero `.techcomputer-public-path` como se indica en el paso 7.

1. En la PC ejecuta de nuevo `bash herramientas/empaquetar.sh --solo-app` y sube **solo `app-AAAAMMDD.zip`**. El paquete `datos` local ya no se importa en producción.
2. En Terminal, `cd ~/techcomputer` y, con el PHP 8.3 correcto, ejecuta `php artisan down`. Descomprime `unzip -o app-AAAAMMDD.zip`. El ZIP no lleva `.env`, `.techcomputer-public-path`, fotos, bases ni caché de Icecat; **no borres la carpeta de instalación ni reemplaces sus datos**.
3. En la opción B, copia `public/build/`, el índice preparado y los archivos estáticos con estos comandos. Se excluyen `uploads` y el índice original de Laravel; **no borres `CARPETA_PUBLICA/uploads`**. No necesitas editar `bootstrap/app.php` ni el índice en el servidor:

    ```bash
    rsync -a --exclude='/uploads' --exclude='/index.php' ~/techcomputer/public/ "$CARPETA_PUBLICA/"
    cp ~/techcomputer/deploy/public_html/index.php "$CARPETA_PUBLICA/index.php"
    cp ~/techcomputer/deploy/public_html/.techcomputer-public "$CARPETA_PUBLICA/.techcomputer-public"
    ```

4. Si hay archivos con permisos heredados, aplica el bloque de permisos del paso 7. Ejecuta `php artisan optimize:clear`, `php artisan migrate --force`, `php artisan optimize` y `php artisan up`. **Sin `--seed`, sin importar SQLite otra vez y sin `--forzar`.**
5. Revisa la tienda, el portal y Cron; elimina el ZIP de aplicación del servidor.

## Limpieza inicial en producción

Desde la Terminal del hosting, en `~/techcomputer` y con PHP 8.3:

1. Respalda MySQL desde cPanel y conserva el respaldo privado.
2. Revisa los conteos: `php artisan cotizaciones:borrar-pruebas --simular`.
3. Ejecuta `php artisan cotizaciones:borrar-pruebas` y confirma el borrado de todas las cotizaciones. Las garantías se conservan, con su referencia a cotización en null; los folios COT reinician.
4. Ejecuta `php artisan clientes:publico-general`. Puedes repetirlo sin duplicar el cliente. Usa el CP de `setting('tax_zip')` o el CP identificado en el domicilio del negocio; si no está configurado, queda en null.

## Instalación vacía (solo si no vas a conservar datos)

Usa el paquete de aplicación y una base nueva. Crea una `APP_KEY` nueva únicamente para esa instalación vacía; configura `OWNER_EMAIL` y `OWNER_PASSWORD` en su `.env` privado. Ejecuta `php artisan migrate --force --seed` para crear el dueño y los ajustes iniciales. No ejecutes `DemoSeeder` en producción. Este camino no se usa para la primera subida con tus datos.

## R33: robots y host oficial

Configura `APP_URL=https://techcomputer.com.mx` y `APP_ENV=production`; renueva la caché con `php artisan optimize:clear` y `php artisan optimize`. El middleware redirige el host www a HTTPS sin www conservando ruta y consulta. Una redirección HTTPS previa del hosting puede añadir un salto antes de Laravel: revisa la opción de cPanel si la prueba HTTP www muestra dos saltos. Los archivos estáticos los sirve Apache directamente.

El antiguo `public/robots.txt` contiene exactamente `User-agent: *` y `Disallow:`. `.htaccess` excluye archivos físicos del front controller y `rsync -a` sin `--delete` conserva los que ya existen: por eso quitarlo del ZIP no basta. Después de extraer el ZIP y copiar los archivos públicos, borra la copia antigua **tanto en opción A como B** (en cPanel puedes usar el Administrador de archivos):

```bash
rm "$CARPETA_PUBLICA/robots.txt"
```

Si quedó una copia en `~/techcomputer/public/robots.txt`, elimínala también. Confirma que `/robots.txt` anuncia el sitemap absoluto antes de cerrar el despliegue. No se requiere migración para R33.

## R38: imágenes, velocidad móvil y errores

No hay variables nuevas en `.env` ni migraciones de R38. Sube el paquete de aplicación y copia **también `public/.htaccess` y `public/img/`** a la carpeta pública del dominio si usas la opción B. Conserva `uploads/`. Renueva las cachés con `php artisan optimize:clear` y `php artisan optimize` usando PHP 8.3.

El Cron existente (`php artisan schedule:run` cada minuto) toma automáticamente `imagenes:variantes --limit=25` cada 15 minutos, sin traslapes. No agregues otra entrada de Cron. Genera `foto.webp.400w.webp` y `foto.webp.800w.webp` junto al original para productos y equipos existentes; también prepara las versiones del logo personalizado. Las fotos nuevas subidas al portal o descargadas por Icecat generan sus variantes al guardarse. Requiere GD con WebP, ya utilizado por la aplicación. Si falta una variante o GD no soporta WebP se conserva el original; fotos pequeñas no se amplían. El límite controla originales pendientes, no el número de archivos. El avance queda en `storage/logs/cron.log`. No hace falta ejecutar el comando manualmente; para una revisión puntual puedes usar `php artisan imagenes:variantes --limit=25`.

Apache aplica un año `immutable` a estáticos de `build/`, 30 días a `uploads/` y compresión cuando los módulos están disponibles. No agregues caché global de HTML en Cloudflare. Tras subir, verifica una URL real con hash de `build/`, una foto y `/`: `curl -I URL`; solo los estáticos deben recibir esas cabeceras. Comprueba también que una dirección inexistente devuelve 404 y muestra “Página no encontrada”, y que `APP_DEBUG=false` sigue configurado. Las páginas 500/503 no dependen de la base ni del manifest de Vite.

Para repetir PageSpeed Insights sin clave después de desplegar, ejecuta este bloque en una computadora con `curl` (cinco peticiones móviles secuenciales). Un HTTP 429 es una medición fallida por cuota, no un puntaje de rendimiento:

```bash
mkdir -p /tmp/r38/despues-produccion
while read -r name path; do
    curl --get --silent --show-error --max-time 180 \
        --data-urlencode "url=https://techcomputer.com.mx${path}" \
        --data-urlencode 'strategy=mobile' \
        --output "/tmp/r38/despues-produccion/${name}.json" \
        --write-out "${name}: HTTP %{http_code}\n" \
        https://www.googleapis.com/pagespeedonline/v5/runPagespeed
done <<'PAGES'
inicio /
categoria /tienda/pcs-armadas
producto /producto/access-point-linksys-ac1300-mu-mimo-867mbps-24-5ghz-lapac1300cw
armador /arma-tu-pc
servicio /servicio-tecnico
PAGES
```

Revisa `lighthouseResult` para laboratorio y `loadingExperience` / `originLoadingExperience` para CrUX; distingue datos de URL de datos de origen. La comparación local, sus límites y las capturas están documentados en `docs/seo-auditoria.md`, sección “R38 implementada”.

## R43b: apertura del punto de venta sin internet

Sube `public/pos-sw.js` a la raíz pública del dominio junto con el nuevo `public/.htaccess` y la compilación completa de `public/build/`. En la opción B copia también esos archivos a `CARPETA_PUBLICA`. No hay migraciones ni variables nuevas. El registro requiere HTTPS y usa el scope `/admin/punto-de-venta`; no necesita `Service-Worker-Allowed` porque el archivo se sirve desde `/`.

`/pos-sw.js` debe responder con `Cache-Control: no-cache` y un tipo JavaScript. **Cloudflare no debe cachearlo**, incluso con su caché estándar de extensiones `.js`. Crea una Cache Rule con expresión `(http.request.uri.path eq "/pos-sw.js")` y elegibilidad **Bypass cache**; dale prioridad sobre reglas generales para JavaScript o “Cache Everything” (colócala después de las reglas que podrían sobrescribirla). Si una Page Rule antigua cachea `*.js`, excluye `/pos-sw.js` de esa regla o agrega una excepción de bypass con mayor prioridad. Purga la URL si ya estuvo cacheada. Verifica con `curl -I https://techcomputer.com.mx/pos-sw.js`: `Cache-Control: no-cache` y `CF-Cache-Status: BYPASS` o `DYNAMIC`, nunca `HIT` ni un `Age` creciente. Conserva la caché larga de `/build/assets/*`.

Después de cada despliegue abre el punto de venta con internet en cada computadora y espera a que termine la carga. Se conserva una sola copia del HTML y los recursos con hash que necesita; al guardar una nueva compilación se podan los anteriores. El resto de las páginas, las solicitudes Inertia y las respuestas JSON siguen usando la red. Cerrar sesión elimina las cachés de esta copia, sin borrar la bandeja de ventas en IndexedDB.

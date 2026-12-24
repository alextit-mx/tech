# Encargo R22: borrar cotizaciones de prueba y cliente "Público en general"

## Contexto
El sitio ya está en producción (MySQL, hosting compartido) con los datos migrados desde local. Entre ellos vienen
cotizaciones de prueba. El dueño quiere empezar limpio y tener un cliente genérico para ventas de mostrador. Los dos
comandos se correrán en el hosting por Terminal, así que deben funcionar en MySQL y en SQLite.

## Cambios
1. **Comando `cotizaciones:borrar-pruebas`** (en `app/Console/Commands/`):
   - Muestra cuántas cotizaciones y partidas hay, y qué registros de otras tablas las referencian. Busca **todas** las
     referencias a `quotes` en las migraciones y los modelos (por ejemplo, `warranties.quote_id`).
   - Pide confirmación con `confirm` (por defecto, no). `--force` la salta. `--simular` solo muestra los conteos y no
     borra.
   - En una transacción:
     - borra todas las partidas y todas las cotizaciones;
     - las referencias de otras tablas quedan en null según su llave foránea;
     - no borres garantías, órdenes de servicio, clientes, productos ni usuarios;
     - borra de `sequences` las claves `COT-%`, para que el siguiente folio sea `COT-<año>-0001` (ver
       `app/Support/Folio.php`).
   - Si alguna tabla referencia `quotes` con restrict (sin null ni cascade), no borres nada y di cuál es.
   - Si existen archivos guardados de cotizaciones (PDF u otros), bórralos también. Si no hay, nada.
   - Al final imprime lo que borró y el siguiente folio.
2. **Comando `clientes:publico-general`**:
   - Crea o actualiza, sin duplicar aunque se corra varias veces, un cliente con:
     - `kind = mostrador`;
     - `name` "Público en general" y `legal_name` "PUBLICO EN GENERAL";
     - `rfc` "XAXX010101000", `tax_regime` "616" y `cfdi_use` "S01";
     - `tax_zip`: el CP del negocio si está en los ajustes (`setting()`), si no null;
     - sin teléfono ni correo.
   - Busca el existente por RFC `XAXX010101000` con `kind = mostrador`.
   - Comprueba que el régimen 616 y el uso S01 existan en `App\Support\Sat`. Si falta alguno, agrégalo con su
     descripción del SAT.
   - Imprime el id y si lo creó o lo actualizó.
   - Revisa que el PDF de la cotización y el buscador de clientes lo muestren bien sin teléfono.
3. **`herramientas/empaquetar.sh --solo-app`**: genera solo `app-AAAAMMDD.zip`, con la misma comprobación de permisos.
   Sin opciones, el script se comporta igual que hoy.
4. **`sistema/DEPLOY.md`**:
   - en "Actualizaciones posteriores", el paso 1 usa `--solo-app`;
   - agrega una sección corta, "Limpieza inicial en producción", con estos pasos:
     1. respaldar MySQL;
     2. `php artisan cotizaciones:borrar-pruebas --simular`;
     3. el mismo comando sin `--simular`;
     4. `php artisan clientes:publico-general`.
5. **Pruebas (Feature)**:
   - el borrado con partidas y una garantía ligada: la garantía se queda, con `quote_id` en null;
   - el reinicio del folio: la siguiente cotización sale `COT-<año>-0001`;
   - `--simular` no borra;
   - si se responde "no" a la confirmación, no borra;
   - el cliente genérico se crea una vez y, al correrlo otra vez, se actualiza sin duplicarse.
6. **Regenera solo el zip de la app** con `--solo-app`.

## IMPORTANTE
- **No corras `cotizaciones:borrar-pruebas` sin `--simular` contra la base de desarrollo**
  (`database/database.sqlite`), solo en las pruebas. `clientes:publico-general` sí puedes correrlo en local.
- No toques el diseño. Sin migraciones nuevas ni comandos `catalogo:*` o `equipos:*`.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- `php artisan cotizaciones:borrar-pruebas --simular` en local muestra los conteos y no borra nada (cuenta antes y
  después).
- Reportas los archivos cambiados y el nombre del zip nuevo.

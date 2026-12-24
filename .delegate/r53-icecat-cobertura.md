# Encargo R53: cobertura de Icecat (respuestas 400, mejores búsquedas y reporte por marca)

## Contexto (datos reales del hosting, 26 nov 2026)
- El Cron funciona. `icecat_last_run`: `remaining 0`, `total 3883`, `with_photos 1711`. Ya no queda nada en cola.
- Caché de Icecat en producción, **por consulta** (no por producto): 200 → 1,612 · **400 → 817** · 403 → 1,392 ·
  404 → 922 · **0 → 29**.
- 403 = solo en Full Icecat (de paga). 404 = Icecat no lo tiene. **Los 400 y los 0 son sospechosos**: probablemente la
  consulta va mal armada (GTIN inválido, marca con nombre distinto al de Icecat, número de parte con caracteres de
  más) o fue un error de red. Hoy esperan 30 días igual que un 404.
- El catálogo viene de varios mayoristas y trae marcas que Icecat no tiene (Naceb, Stylos, Royal Talent…). El dueño
  necesita saber, por marca, qué falta y por qué, para decidir de dónde sacar fotos y fichas.

## Lee primero
- `app/Support/Hardware/Icecat.php` (`queries()`, `find()`, `cached()`, `isPending()`, `gtin()`),
  `app/Console/Commands/EnrichIcecat.php`, `app/Support/Hardware/IcecatSpecs.php`, `docs/r30.md`.
- `app/Http/Controllers/Admin/PendingSpecsController.php`, `app/Support/PendingSpecs` (o donde viva) y
  `resources/js/pages/admin/PendingSpecs.vue` (panel de la última corrida).
- Las pruebas de Icecat existentes en `tests/`.

## 1. Diagnóstico de los 400 (antes de cambiar código)
- Toma ~30 consultas con código 400 de la caché local `storage/app/icecat/` (mezcla GTIN y marca + número de parte).
  Si la caché local no tiene suficientes, arma las consultas con la lógica actual a partir de productos de la base local.
- Repítelas contra Open Icecat con el `ICECAT_USERNAME` del `.env` local (≈1 petición por segundo) y guarda el mensaje
  de error que devuelve Icecat. No imprimas ni guardes credenciales.
- Clasifica las causas en `docs/r53.md` con ejemplos: nombre del producto → consulta enviada → respuesta.

## 2. Corregir las consultas
- Según el diagnóstico: validar GTIN (largo y dígito verificador; no enviar los inválidos), normalizar el número de
  parte (prefijos/sufijos de mayorista, espacios, caracteres que Icecat rechaza) y alias de marca hacia el nombre que
  usa Icecat (tabla editable en `config/icecat.php`, con los casos que encuentres).
- Mejorar la extracción del número de parte desde el nombre para los productos que hoy no generan ninguna consulta.
  Reporta en `docs/r53.md` cuántos productos de la base local no generan consulta antes y después.
- Guardar en la caché el mensaje de error de Icecat (`message`) junto a `code`. Los archivos viejos sin `message`
  deben seguir leyéndose igual.

## 3. Reintentos correctos
- 400, 0 y 5xx **no** esperan 30 días: si la consulta cambió (llave nueva) se hace en la siguiente corrida; si es la
  misma, se reintenta tras 1 día, máximo 3 intentos. 403 y 404 conservan los 30 días.
- Opción `--reintentar-errores` en `catalogo:icecat`: fuerza ya las consultas con 400/0/5xx (para correrla una vez en
  el hosting al subir esto). Respeta `--limit`, `--max-segundos` y `--simular`.

## 4. Reporte de cobertura por marca
- En Admin → Fichas pendientes, sección o pestaña **"Cobertura de fotos"** (mismos permisos que el panel): por marca,
  productos totales, con foto, encontrados en Icecat, solo en Icecat de paga (403), no existen en Icecat (404),
  error de consulta, sin código para buscar. Orden por productos **con existencias y sin foto**. Clic en una marca →
  Admin → Productos filtrado por esa marca con el chip "sin foto" (usa los filtros que ya existen).
- Botón para descargar el reporte en CSV.
- El estado es **por producto**: cuenta como 403 si ninguna consulta dio 200 y alguna dio 403; 404 si todas dieron
  404; etc. Define y documenta la prioridad. El cálculo es pesado (3,900 productos): guárdalo ya calculado y
  refréscalo al final de cada corrida de `catalogo:icecat` (no en cada carga de la página).
- Comando `catalogo:icecat-reporte` que imprime el mismo resumen en tabla, para la Terminal de cPanel.

## 5. Pruebas
- GTIN válido/inválido, normalización del número de parte, alias de marca y extracción desde nombres reales (toma
  casos de la base local).
- Reintentos: 400/0 se reintentan, 403/404 no antes de 30 días, tope de intentos, `--reintentar-errores`.
- Reporte: conteos por producto con una caché falsa.

## Terminado cuando
- `docs/r53.md` tiene las causas de los 400 con ejemplos y el antes/después de una simulación sobre la base local
  (cuántos 400 pasan a 200, 403 o 404, y cuántos productos más generan consulta).
- `bash .delegate/verify.sh types`, `check`, `test` y `build` en verde (cada uno por separado; el script solo toma su
  primer argumento).
- `docs/r53.md` incluye los pasos para el hosting: qué archivos subir y qué comandos correr
  (`catalogo:icecat --reintentar-errores --imagenes ...` y `catalogo:icecat-reporte`).

## No hagas
- No escribas productos en la base de desarrollo: usa `--simular`. No corras migraciones ni seeders sobre ella (las
  pruebas usan SQLite en memoria; esas sí).
- No borres la caché de Icecat existente.
- No toques el sitio público ni otras secciones del portal.
- Sin commits.

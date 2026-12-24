# Encargo R59 (URGENTE): subir Excel para actualizar precios y agregar productos nuevos

## Objetivo
En **Productos** del portal (`/admin/products`), junto a "Descargar Excel", agregar un botón **"Subir Excel de
precios"**. Se sube un .xlsx completo y el sistema:
- actualiza los productos que ya existen (por SKU);
- crea los que no existen;
- **nunca borra, archiva ni oculta productos** que no vengan en el Excel. Solo toca las filas del archivo.

Primero muestra una **revisión** de lo que va a pasar y no guarda nada hasta que el usuario confirma.

## Lee primero
- `app/Console/Commands/ImportProducts.php`: la importación actual por consola (CSV), con su lógica de categorías
  nuevas, marcas, `SpecExtractor`, `uniqueSlug`, `PriceChange`, `equipos:revisar` y `PendingSpecs::forgetCounts()`.
- `../herramientas/lista_precios.py`: convierte la lista del proveedor (columnas `ID | PRODUCTO | PRECIO | CENTRO |
  24H`) en filas normalizadas: condición (Remate, Caja abierta…), garantía, categoría por reglas, marca, nombre
  bonito y la regla de publicado.
- `app/Http/Controllers/Admin/AdminController.php`: `exportProducts` (columnas del Excel que descarga el portal) y
  `saveProduct`/`quick`/`bulk` (quién puede cambiar costo y cómo se registra `PriceChange`).
- `app/Support/Xlsx.php`: escritor de xlsx propio. Sin librerías: el hosting es cPanel compartido.
- `resources/js/pages/admin/Products.vue` y el patrón de modales y avisos del portal (R55/R56: `useModal`,
  `portal/notify.ts`).

## Cambios
1. **Lector xlsx** sin dependencias nuevas de Composer. Agrega `Xlsx::read(string $path): array` (o una clase
   hermana) que devuelva las filas de la primera hoja como listas de texto. Debe manejar:
   - sharedStrings;
   - inlineStr;
   - números;
   - celdas vacías por referencia (`A1`, `C1`…).
2. **Detección de formato** por la fila de encabezados: busca en las primeras 5 filas, sin importar mayúsculas,
   acentos ni espacios.
   - **A. Lista de precios del proveedor**: encabezados `ID`, `PRODUCTO`, `PRECIO`, `CENTRO`, `24H`. Porta a PHP las
     reglas de `lista_precios.py`: condiciones, garantía, `category_of`, `brand_of`, `pretty` y regla de publicado.
     Que el resultado sea igual al del script, aunque sea por tabla. No cambies el script de Python.
   - **B. Excel que descarga el portal** (`exportProducts`): encabezados `SKU`, `Producto`, `Precio con IVA`, etc.
     Solo usa las columnas que vengan: `Producto`, `Categoría` (por nombre), `Marca` (por nombre; se crea si no
     existe), `Costo`, `Moneda`, `Precio con IVA`, `Precio en tienda` (Cotizar/Visible), `Existencia`,
     `Llega en 24 h`, `Publicado`, `Destacado` (Sí/No) y `Garantía (meses)`. Ignora `Fotos`, `Margen`, `Nota`,
     `Enlace` y `Actualizado`.
   - Si no reconoce el formato: error claro que diga qué encabezados se esperan.
   - Precios: acepta `1234.5`, `1,234.50` y `$1,234.50`. Si el precio es negativo o no es número, esa fila va como
     error y no se aplica.
3. **Reglas al aplicar**: un servicio nuevo, p. ej. `app/Services/Catalog/PriceListImport.php`. Lo usa el portal;
   el comando de consola queda como está.
   - Se busca por SKU. **No se borra, no se archiva y no se oculta nada** que no venga en el archivo; no existe la
     opción `ocultar-faltantes` aquí.
   - Si el SKU pertenece a un producto **archivado** (soft-deleted), **no se restaura**: se cuenta como "archivado,
     no se tocó".
   - **Existentes, formato A**: actualiza solo:
     - precio, con `PriceChange` y `user_id` del usuario;
     - existencia y "llega en 24 h";
     - garantía, si viene;
     - la nota de condición (Remate/Caja abierta/Descontinuado), si cambió.

     **No** cambia nombre, categoría, marca, slug, costo, fotos, fichas ni Icecat, `price_mode` ni `is_published`.
     Esto es para no deshacer lo que se editó a mano y no quitar nada de la tienda.
   - **Existentes, formato B**: aplica las columnas que vengan.
     - El costo y la moneda solo se aplican si el usuario puede `view-margins`; si no, se ignoran y la revisión lo
       dice.
     - Categoría desconocida: se conserva la actual y se reporta.
   - **Nuevos, los dos formatos**:
     - se crean igual que en `ImportProducts`: categorías nuevas de `NEW_CATEGORIES`, marca, `SpecExtractor`,
       `uniqueSlug` y `cost_currency` MXN;
     - se publican solo con precio > 0 y existencia (centro + 24 h) > 0;
     - en formato B, si no traen una categoría válida, la fila va como error.
   - Todo dentro de `DB::transaction`. Al final, como el comando: `equipos:revisar` y
     `PendingSpecs::forgetCounts()`. Usa `set_time_limit` amplio: la lista real tiene unas 4,000 filas.
4. **Rutas** dentro del grupo `can:edit-products`:
   - `POST /admin/products/import/preview`: recibe el archivo (`.xlsx`, máximo 10 MB). Lo guarda en
     `storage/app/imports/{token}.xlsx` y devuelve la revisión sin guardar nada.
   - `POST /admin/products/import/apply`: recibe `{token}`, vuelve a leer ese archivo, aplica y borra el archivo.
     Los tokens tienen más de 24 h se limpian.

   La revisión devuelve:
   - formato detectado y filas leídas;
   - cuántos **nuevos**, **actualizados**, **cambios de precio**, **sin cambios**, **archivados no tocados** y
     **con error**;
   - hasta 15 ejemplos de cambios de precio (SKU, producto, antes → después);
   - hasta 30 errores (fila y motivo).
5. **Interfaz** (`Products.vue`):
   - El botón "Subir Excel de precios" (ícono `Upload`) va junto a "Descargar Excel", con el mismo estilo.
   - Abre un modal con el patrón de R55:
     1. elegir archivo (también arrastrándolo);
     2. botón "Revisar";
     3. resumen con los conteos, los ejemplos y los errores, más el texto fijo "No se borra ni se oculta ningún
        producto que no venga en el archivo";
     4. botón **"Aplicar cambios"**, deshabilitado si no hay nada que aplicar;
     5. aviso de éxito con el sistema de avisos del portal y recarga del listado.
   - Sin conexión: el botón dice que necesita internet, como otros módulos que no funcionan sin conexión.
   - Debe verse bien en PC y tablet.
6. **Pruebas** en `tests/Feature/Admin/PriceListImportTest.php`. Genera los xlsx de prueba con `Xlsx::write`.
   - Formato A:
     - un SKU existente cambia precio y existencia (con `PriceChange`) y conserva nombre, categoría y
       `is_published` editados a mano;
     - un SKU nuevo se crea y se publica según la regla;
     - un producto que no viene en el archivo no cambia;
     - un archivado no se restaura.
   - Formato B: ciclo completo `exportProducts` → cambiar un precio → importar → solo cambia ese.
   - La revisión no guarda nada.
   - Sin permiso → 403. Archivo inválido o encabezados desconocidos → error claro.

## Terminado cuando
- Las pruebas nuevas y todas las existentes pasan: `php artisan test`, y `npm run build` sin errores de TypeScript.
- Con la lista real `../importacion/LP_NOVIEMBRE_importar.csv` como referencia, las filas que produce el parser
  PHP para el `LP_NOVIEMBRE.xlsx` coinciden con ese CSV en sku, nombre, categoría, marca, precio, existencias,
  garantía, publicado y condición. Si el xlsx original no está en el repo, arma una prueba con 20–30 filas
  representativas del CSV, convirtiéndolas de regreso al formato A.
- Al final, reporta los archivos cambiados y cómo lo probaste.

## No hagas
- No agregues paquetes de Composer ni de npm.
- No cambies `ImportProducts.php` ni `lista_precios.py`, salvo extraer helpers compartidos sin cambiar su
  comportamiento.
- No toques ventas, cotizaciones, el sitio público ni la lógica de modo sin internet de otros módulos.
- No hagas commit.

# Encargo R30: Icecat para todo el catálogo (fotos y ficha) y proceso continuo

## Objetivo
Hoy el Cron (`catalogo:icecat --pendientes --imagenes --limit=25`, cada 15 min) solo revisa productos de categorías con
`builder_slot` (Arma tu PC). En producción ya las terminó: 3,882 productos, solo 378 con foto, `processed: 0`.

El dueño quiere que busque **todos los productos del catálogo**, y que al terminar siga solo con los productos nuevos
que lleguen en cada importación, sin intervención.

## Lee primero
- `sistema/app/Console/Commands/EnrichIcecat.php`, `app/Support/Hardware/Icecat.php` (`isPending`, `queries`,
  `addImages`, `gallery`), `IcecatSpecs`, `app/Support/PendingSpecs.php` y `routes/console.php`.
- `resources/views/site/shop/product.blade.php`: la ficha técnica ya acepta entradas `['name' => ..., 'value' => ...]`
  en `specs`.
- `app/Http/Controllers/Admin/PendingSpecsController.php` y `resources/js/pages/admin/PendingSpecs.vue`
  (`icecatLastRun`).
- `tests/Feature/IcecatTest.php`.

## Cambios
1. **Alcance: todo el catálogo.**
   - Sin `--slot`, el comando recorre todos los productos; `--slot=` sigue limitando a esas ranuras.
   - Lo de Arma tu PC funciona exactamente igual que hoy (mapeo por ranura, conflictos, `pendientes.csv`, armados).
   - Los productos sin `builder_slot` no entran a `pendientes.csv` ni a Fichas pendientes.
2. **Productos fuera de Arma tu PC.** Con los datos de Icecat:
   - fotos con el mismo `addImages` (WebP, máximo 6, solo si el producto no tiene fotos);
   - **ficha técnica genérica** en `specs`, con entradas `{name, value}` en español, de 8 a 14 características
     principales de Icecat (las más útiles para comprar; sin vacías ni repetidas). Fuente `icecat` en
     `spec_sources`;
   - `short_description` y `description` desde el resumen y la descripción de Icecat, **solo si están vacíos**;
   - nunca sobrescribe datos con fuente `manual`, y nunca toca nombre, precio, costo, existencias, categoría, marca
     ni publicación;
   - revisa que el editor de productos del portal muestre o conserve esas entradas sin romperse, y que la
     compatibilidad del armador las ignore.
   - **Número de parte:** para estos productos, el token del nombre se usa solo si parece un código de modelo (letras
     y dígitos, al menos 4 caracteres, con al menos un dígito); si no, solo se consulta por GTIN.
3. **Prioridad de la cola:**
   1. publicados con existencia (`stock + stock_24h > 0`) y sin fotos;
   2. con existencia;
   3. publicados;
   4. el resto, por id.
4. **Reintentos de fotos:** un producto que ya tiene datos de Icecat en caché, que tiene galería y que tiene 0 fotos
   (por ejemplo, porque se acabó el tiempo a la mitad) cuenta como pendiente. Sus fotos se bajan usando la caché, **sin
   volver a consultar Icecat**.
5. **Proceso continuo:**
   - los productos nuevos (sin consulta en caché) quedan pendientes solos y el Cron los toma en su orden de prioridad;
   - los no encontrados se reintentan a los 30 días, como hoy;
   - el horario y el límite del Cron se quedan igual (cada 15 min, `--limit=25`, `--max-segundos=240`), salvo que
     midas que cabe más dentro de los 240 s; en ese caso explícalo.
6. **Avance visible para el dueño:**
   - `icecat_last_run` guarda además `remaining` (productos pendientes de consultar o de fotos en todo el catálogo),
     `with_photos` y `total`;
   - en Fichas pendientes, el bloque de última corrida muestra, por ejemplo, "Catálogo: 1,240 de 3,882 con foto · 2,410
     por revisar en Icecat", y "Al día: solo se revisarán productos nuevos" cuando `remaining` es 0;
   - calcularlo no debe hacer peticiones a Icecat (solo la caché local).
7. **Pruebas** (`Http::fake`, nunca Icecat real):
   - producto fuera de Arma tu PC: recibe fotos, ficha genérica y descripciones vacías llenas; no pisa descripciones
     ni datos `manual`;
   - el número de parte inválido no se consulta;
   - el orden de prioridad;
   - el reintento de fotos desde la caché sin petición nueva;
   - un producto nuevo queda pendiente y uno encontrado no se vuelve a consultar;
   - `remaining`, `with_photos` y `total` correctos;
   - Arma tu PC sigue igual (las pruebas actuales pasan sin cambiar lo que esperan).
8. **Prueba real limitada:**
   - con una **copia temporal** de `database/database.sqlite` (variable `DB_DATABASE` apuntando a la copia), corre
     `catalogo:icecat --simular --limit=15` sobre productos fuera de Arma tu PC;
   - reporta cuántos encontró, ejemplos de la ficha genérica que se guardaría (3 productos) y si hubo coincidencias
     dudosas;
   - reporta el tamaño promedio de las fotos WebP que ya existen en `public/uploads/products`, para estimar el disco
     de unas 3,500 fichas más.
9. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No escribas en la base de desarrollo: solo la copia temporal. Sin migraciones, salvo que sea imprescindible, y en
  ese caso solo agregar.
- No cambies el diseño del sitio público ni del portal, salvo el texto de avance del punto 6.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados, el resultado de la prueba real limitada, el tamaño promedio de las fotos y el
  nombre del zip.

# Encargo R51: "Cotización + anexos" (fichas de productos sin precio, con membrete)

## Objetivo (decisiones del dueño)
- El botón actual de PDF se queda igual: es la **cotización normal**.
- Se agrega **"Cotización + anexos"**: un solo PDF que primero trae la cotización normal **idéntica** y, a partir de
  una hoja nueva, un **anexo de fichas de productos**.
- **Formato compacto:** varios productos por hoja. Cada ficha lleva foto (si tiene), marca, modelo, SKU, nombre,
  descripción y especificaciones principales, y la cantidad cotizada. **Sin precios** ni importes en el anexo.
- **Membrete** (encabezado y pie de la cotización normal) en todas las hojas del anexo.
- La versión con anexos la descarga el personal desde el portal y el cliente desde su enlace público y desde el chat.

## Lee primero
- `app/Support/QuotePdf.php`, `app/Support/Pdf.php` (motor PDF e imágenes; ver `docs/` de R26 "PDF imágenes"),
  `resources/views/pdf/quote.blade.php` y `resources/views/pdf/partials/*` (membrete).
- `app/Http/Controllers/Admin/QuoteController.php` (`pdf`), `app/Http/Controllers/Site/PublicQuoteController.php`,
  `routes/web.php` (`quotes.pdf`, `quotes.public.pdf`).
- `resources/js/pages/admin/QuoteEditor.vue` (botón PDF actual), `resources/views/site/quote.blade.php`
  (página pública).
- Cómo muestra la ficha pública las especificaciones (`resources/views/site/shop/product.blade.php` y lo que use
  para etiquetas y formato de `specs`): reutiliza esas mismas etiquetas legibles.
- Chat: `app/Services/Assistant/AssistantTools.php` (resultado `quote`) y `resources/js/site/assistant.js`
  (`quoteCard`).

## Cambios
1. **`QuotePdf::withAnnex(Quote $quote)`** (o similar) y una vista `pdf/quote-annex.blade.php` que:
   - incluya la cotización normal sin modificarla, sin duplicar su código;
   - fuerce un salto de hoja y agregue el título "Anexo · Fichas de productos" con folio y fecha;
   - muestre una cuadrícula compacta, p. ej. 2 columnas, con cada ficha sin partirse entre hojas
     (`page-break-inside: avoid`);
   - lleve en cada ficha: foto (variante pequeña ya optimizada; reutiliza lo que hace `Pdf` con imágenes WebP),
     marca, modelo, SKU, nombre, descripción corta (recortada a ~350 caracteres sin cortar palabras) y hasta ~10
     especificaciones principales con etiquetas legibles. Agrega la garantía en meses si existe y la cantidad
     cotizada;
   - resuelva casos especiales:
     - partidas libres (sin `product_id`): solo descripción, sin foto;
     - un producto repetido en varias partidas: una sola ficha con la cantidad sumada;
     - un producto borrado: lo que haya quedado copiado en la partida.
2. **Rutas:**
   - portal: `GET /admin/quotes/{quote}/pdf-anexos` (`quotes.pdf.annex`), mismos permisos que `quotes.pdf`;
   - pública: `GET /cotizacion/{token}/pdf-anexos` (`quotes.public.pdf.annex`), mismas reglas y límites que
     `quotes.public.pdf` (token inválido = 404).
   - Nombre de archivo `FOLIO-anexos.pdf`.
3. **Portal (`QuoteEditor.vue`):** junto al botón actual, uno nuevo "Cotización + anexos". Si en la lista de
   cotizaciones hay acciones de PDF, agrega también ahí la opción.
4. **Página pública de la cotización:** botón "PDF con fichas técnicas" junto a "Descargar PDF".
5. **Chat:** en el resultado `quote` de `crear_cotizacion` agrega `pdf_anexos` (URL pública). **No** lo agregues a
   `data` (lo que se manda al modelo). En `quoteCard` de `assistant.js` agrega el enlace "PDF con fichas", con el
   mismo estilo de los botones existentes, sin tocar la lógica del chat.

## Pruebas
- Feature:
  - las dos rutas responden PDF (`application/pdf`) y con los permisos correctos (invitado al portal: redirección
    o 403; token inválido: 404);
  - renderiza la vista del anexo a HTML y comprueba: nombre, SKU, especificación y garantía presentes; partida libre
    presente; producto repetido una vez con cantidad sumada; **ningún precio** del anexo (los importes de las
    partidas no aparecen en el HTML del anexo);
  - el PDF normal no cambia: su prueba existente sigue pasando.
- Ajusta `AssistantTest` y `tests/e2e/assistant.spec.ts` si cambias la forma de `quote` (mantén lo que verifican).

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y `npx playwright test assistant` pasa.
- Guarda en `/tmp/r51/` un PDF de ejemplo con 6 productos (con y sin foto, una partida libre) y la imagen PNG de la
  primera hoja del anexo.

## No hagas
- No cambies el PDF normal ni sus textos. No corras `verify.sh migrate` ni `all`; usa una base temporal para el
  ejemplo y no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

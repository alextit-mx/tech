# Encargo R26: imágenes del PDF en el hosting

## Qué falla
En producción, el PDF de la cotización (y también los de orden de servicio y garantía, que usan
`resources/views/pdf/partials/top.blade.php`) sale sin logo ni decoraciones: en su lugar aparecen el texto alternativo
"Tech Computer" y un recuadro roto.

**Causa:** las imágenes se cargan por ruta de disco bajo `public_path()`:
- el logo, con `Branding::pdfLogoPath()`;
- `img/pdf/stripes.svg` y `img/pdf/rule.svg`.

En el hosting, `public_path()` es `/home1/techcom5/public_html`, una carpeta hermana de la app
(`/home1/techcom5/techcomputer`). El `chroot` de dompdf por defecto es `base_path()`, así que dompdf bloquea las
imágenes que quedan fuera de esa carpeta. En local no pasa porque `public/` está dentro de la app.

## Corrección
1. `app/Support/Pdf.php`: pasa `chroot` con `base_path()` y `public_path()` (en ese momento, no desde la config
   cacheada), más la carpeta del disco `uploads` si no queda dentro de las anteriores. Revisa si hay otros lugares que
   generen PDF sin pasar por `Pdf::stream` y aplica lo mismo.
2. **Prueba:** simula una carpeta pública fuera de `base_path()`, por ejemplo con `usePublicPath` hacia un directorio
   temporal con las imágenes copiadas, y comprueba que el PDF generado incluye las imágenes. Por ejemplo, que dompdf
   no registre advertencias de imagen o que el PDF contenga los objetos de imagen.
3. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No cambies el diseño del PDF ni la base de desarrollo. Nada de secretos. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados.

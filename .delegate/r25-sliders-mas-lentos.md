# Encargo R25: sliders más lentos

## Qué pide el dueño
Siente que los sliders duran muy poco. Eligió "todos un poco más".

## Cambios
1. **Hero (secuencia de armado)**, en `resources/js/site/hero-assembly.js`:
   - `ASSEMBLY_DURATION` pasa de 7800 a **12000** ms y `ASSEMBLY_HOLD` de 2500 a **4000** ms, el tiempo que se
     sostiene el 100 %;
   - las 4 piezas de cada modo se reparten los 8 s restantes, conservando el ritmo distinto de cada modo (`rhythms`);
     escálalos, no los iguales;
   - las animaciones internas (escaneo, palomita, barra) se ajustan a los tramos nuevos, sin verse arrastradas: el
     escaneo dura su tramo y la palomita y la barra siguen siendo rápidas.
2. **Banners** (`resources/views/site/partials/banners.blade.php`) y **carruseles de productos**
   (`resources/views/site/partials/rail.blade.php`): `data-autoplay-interval` pasa de 4500 a **7000**.
3. **No cambian:** la galería de fotos del producto (`product.blade.php`, 4500) ni el valor por defecto de
   `carousel.js`.
4. Ajusta las pruebas que dependen de esos tiempos (por ejemplo `carousel.test.ts`, `hero-assembly.test.ts`,
   `StorefrontMotionTest.php`).
5. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No toques nada más del diseño ni la base de desarrollo. Nada de secretos. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados.

# Encargo R38: velocidad en celular y página 404 del sitio

Implementa la ronda **R38** de `sistema/docs/seo-auditoria.md`. Lee sus secciones "Velocidad móvil", "Causas
verificadas y acciones" y "Cloudflare y próximos pasos de medición".

## Reglas de diseño
Identidad gamer HUD obligatoria (`CLAUDE.md`). **La portada con el emblema de partículas se queda** y debe verse
igual. Optimiza cómo se carga y cuándo se dibuja, no lo que se ve.

## Cambios
1. **Medición "antes" en producción** con la API pública de PageSpeed Insights:
   - `https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=…&strategy=mobile`, sin clave, una petición a la
     vez, sobre las 5 páginas de la tabla de la auditoría;
   - guarda los JSON en `/tmp/r38/antes/` y reporta las métricas de laboratorio y de campo (CrUX), si las hay.
2. **Portada (Three.js y posprocesado):**
   - carga el 3D y `OutputPass` y su cadena después del primer pintado, sin bloquear el LCP; con una imagen o póster
     estático idéntico mientras carga;
   - pausa el ciclo de dibujo fuera de pantalla y con la pestaña oculta;
   - en celular o con `lowPower`: limita el DPR (por ejemplo, a 1.5), reduce partículas y omite el posprocesado si
     su costo no se justifica, conservando el aspecto;
   - revisa qué hay en el bloque de JS común y divídelo si conviene.
3. **Imágenes de producto con tamaños adecuados:**
   - genera variantes WebP de 400 y 800 px de ancho junto a cada foto (sin migración: una convención de nombre al
     lado del archivo original), y usa `srcset` y `sizes` en tarjetas, carruseles, categoría, ficha y galería;
   - las fotos nuevas (subidas en el portal e Icecat con `WebpImage`) generan sus variantes al guardarse;
   - para las existentes, crea un comando `imagenes:variantes {--limit=}` y agrégalo al Cron cada 15 minutos con un
     límite moderado, para que el hosting las procese de a poco. Si falta una variante, se usa la original.
   - El logo del encabezado se sirve a un tamaño cercano al mostrado (2x como máximo).
4. **Ficha de producto (LCP):**
   - la foto principal con `fetchpriority="high"` y sin `lazy`, y las demás con `lazy`;
   - la galería no rota sola mientras la página no haya terminado de cargar (o hasta la primera interacción, lo que
     sea más simple y estable).
5. **CLS:**
   - **categoría** (0.314): reserva el espacio del listado y de las imágenes de las tarjetas (`aspect-ratio` o
     dimensiones efectivas) y de los filtros;
   - **Arma tu PC** (0.801, salto del pie de página al montar Vue): reserva la altura del armador antes de montar,
     para que el pie no se mueva.
6. **Caché de estáticos:**
   - en el `.htaccess` del paquete público, `Cache-Control` de un año `immutable` para `build/` (con hash), unos
     30 días para `uploads/`, y compresión si el hosting lo permite;
   - **no** cachees el HTML.
7. **Página 404 del sitio:**
   - hoy sale la genérica de Laravel con el título en inglés "Not Found";
   - crea `errors/404.blade.php` con el layout del sitio, el título "Página no encontrada | Tech Computer", el
     buscador y enlaces a Tienda, PC gamer (equipos armados), Arma tu PC y Servicio técnico;
   - devuelve código 404 real, con `noindex`;
   - haz lo mismo, más simple, para 500 y 503 (mantenimiento), sin datos internos.
8. **Medición "después"** en local, con el servidor en modo producción y una base temporal:
   - Lighthouse móvil, 3 corridas por página, una a la vez, cerrando el navegador entre corridas;
   - reporta la mediana antes (local, con el código previo vía `git show :<ruta>` o los números de la auditoría) y
     después.
   - Deja documentado el comando para repetir la medición con PageSpeed Insights tras desplegar.
9. **Pruebas:**
   - variantes de imagen (creación, `srcset` y respaldo a la original);
   - 404 con diseño y código correcto;
   - cabeceras de `.htaccess`, si se pueden probar;
   - la portada sigue montando el emblema.
10. **Capturas** de la portada (antes y después, a 1440 y 390, que deben verse iguales), de la 404 y de una
   categoría, en `/tmp/r38-capturas/`.
11. **Documentación:** actualiza `docs/seo-auditoria.md` con una sección "R38 implementada" y `DEPLOY.md` con lo que el
   dueño debe hacer: nada nuevo en `.env`; el Cron toma las variantes solo.

## IMPORTANTE
- Un solo navegador a la vez y revisa `free -m`; detente con menos de 2 GB libres.
- No escribas en la base de desarrollo. Sin migraciones. Nada de secretos. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, con los conteos reales.
- Reportas:
  - la tabla de métricas antes y después;
  - los archivos cambiados;
  - las rutas de las capturas;
  - el zip regenerado con `bash herramientas/empaquetar.sh --solo-app`.

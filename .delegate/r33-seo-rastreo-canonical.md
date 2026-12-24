# Encargo R33: SEO, rastreo y canonical coherentes

Implementa la ronda **R33** de `sistema/docs/seo-auditoria.md`. Lee sus secciones "Rastreo, indexación y enlaces" y
"Rondas propuestas"; ahí están la evidencia y las políticas.

## Cambios
1. **Host único:**
   - en producción, toda petición a `www.techcomputer.com.mx` redirige con 301 a `https://techcomputer.com.mx`,
     conservando ruta y consulta, en un solo salto;
   - hazlo en la app (middleware, con el host tomado de `APP_URL` y activo solo si `APP_URL` no es www), sin
     depender de Cloudflare;
   - `canonical`, `og:url`, enlaces del sitemap y JSON-LD se generan siempre con el host de `APP_URL`, no con el host
     de la petición.
2. **robots.txt:**
   - el que se sirve en producción ("User-agent: * / Disallow:") parece ser el archivo físico `public/robots.txt` de
     Laravel, copiado a `public_html` por el `rsync`, que gana sobre la ruta de `SitemapController`. Compruébalo;
   - si es así, quita el archivo físico del repo y del zip, y agrega a `DEPLOY.md` el paso para borrarlo en el
     servidor (`rm "$CARPETA_PUBLICA/robots.txt"`);
   - revisa que el robots generado anuncie el sitemap absoluto, no bloquee recursos necesarios para mostrar las
     páginas y deje fuera solo rutas operativas.
3. **Paginación y parámetros**, según la tabla "Familia / Política propuesta" del documento:
   - `?page=N` válido: canonical propio con `?page=N` y título con "Página N";
   - `?page=` fuera de rango: 404 real;
   - parámetros de orden, vista y campaña: canonical a la versión sin ellos;
   - filtros (marca, precio, existencia y sus combinaciones): `noindex,follow` y fuera del sitemap;
   - categoría o filtro sin resultados: mensaje útil y `noindex`;
   - `/buscar` sigue en `noindex`.
4. **Sitemap:**
   - solo URLs 200 indexables, con la misma regla que listados y fichas: producto publicado **y** categoría visible.
     Alinea `ShopController::product()` para que un producto de una categoría oculta no se publique indexable;
   - agrega `lastmod` a las páginas principales con una fecha que represente cambios reales;
   - documenta qué actualiza `lastmod` de producto y equipo.
5. **Pruebas de feature** de cada regla:
   - redirección de www con ruta y consulta;
   - canonical de página 2;
   - 404 fuera de rango;
   - `noindex` de filtros y de resultados vacíos;
   - canonical sin parámetros de orden;
   - robots con sitemap;
   - sitemap sin categorías ocultas.

## IMPORTANTE
- No cambies el diseño ni el contenido visible, salvo el "Página N" del título y el mensaje de resultados vacíos.
- No escribas en la base de desarrollo. Sin migraciones. Nada de secretos. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, con los conteos reales.
- Actualizas `docs/seo-auditoria.md` con una sección "R33 implementada" y los pasos de verificación en producción
  para el dueño (curl de www, robots y página 2, e inspección en Search Console).
- Regeneras el zip con `bash herramientas/empaquetar.sh --solo-app` y das su nombre.

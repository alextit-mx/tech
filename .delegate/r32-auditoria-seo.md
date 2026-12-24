# Encargo R32: auditoría SEO del sitio público (solo análisis, sin cambiar código)

## Contexto del negocio
- **Tech Computer**: tienda en Plaza de la Tecnología, CDMX. Datos del negocio en `setting()` y en el layout del sitio.
- Nichos que el dueño quiere crecer:
  1. **PC gamer** (equipos armados, Arma tu PC y componentes), con **envíos a todo México**;
  2. **Soporte y servicio técnico**, **solo en CDMX** (SEO local).
- El dueño ya tiene **Google Search Console** y **Perfil de Negocio de Google**.
- Catálogo: unos 3,900 productos. Muchos aún sin foto ni descripción; R30 los está llenando desde Icecat.

## Skills
Usa las skills de SEO que existan en `/mnt/c/Users/tit/.claude/skills/`:
- `seo` (Addy Osmani), ya instalada;
- `seo-audit`, `schema`, `programmatic-seo` y `ai-seo`, si ya están.

Di cuáles usaste.

## Alcance
1. **Rastreo del sitio en vivo** `https://techcomputer.com.mx`, con cortesía:
   - una petición por segundo como máximo, unas 150 URL;
   - agente de usuario genérico `TechComputer-SEO-Audit`;
   - sin formularios ni carrito;
   - guarda los datos en `/tmp/r32/`.

   Revisa:
   - `robots.txt` y `sitemap.xml` (cobertura, URLs que no deberían estar, `lastmod`);
   - redirecciones: http a https, www a sin www y barra final;
   - páginas 404 y 5xx;
   - `canonical`, `noindex` y parámetros de búsqueda, filtros y orden (riesgo de duplicados);
   - paginación;
   - títulos y descripciones: largos y duplicados;
   - `h1` y jerarquía de encabezados;
   - `lang="es-MX"`, Open Graph y Twitter;
   - imágenes: `alt`, tamaño, formato y `loading`;
   - enlaces internos y páginas huérfanas;
   - profundidad de clics hasta productos y equipos.
2. **Código:**
   - layouts Blade del sitio, `routes/site.php` y la generación del sitemap;
   - meta y JSON-LD de cada tipo de página: inicio, categoría, producto, equipos armados, Arma tu PC, servicio
     técnico, asesoría y contacto;
   - qué falta y qué está mal.
3. **Datos estructurados:**
   - valida el JSON-LD real de cada tipo de página contra lo que pide Google:
     - `Product` y `Offer` en MXN, con `availability`, `brand`, `gtin`, `image`, `shippingDetails` (envío a México) y
       `hasMerchantReturnPolicy`;
     - `BreadcrumbList`;
     - `Organization` y `WebSite`;
     - `LocalBusiness` o `ComputerStore`, con domicilio, `geo`, horario y teléfono;
     - `Service` para soporte en CDMX;
   - propone el JSON-LD correcto para cada una.
4. **Velocidad en celular:**
   - Lighthouse móvil, con Chromium de Playwright y una página a la vez, cerrando el navegador entre corridas;
   - páginas: inicio, una categoría, un producto, Arma tu PC y servicio técnico;
   - reporta LCP, CLS, TBT e INP estimado, y las causas principales. Toma en cuenta que hay Cloudflare enfrente.
5. **Calidad del catálogo para indexar:**
   - productos sin foto, sin descripción o sin existencia: cuántos y cómo tratarlos (indexar o no, `noindex`,
     agotados);
   - títulos de producto duplicados.
6. **Estrategia de búsquedas.** Sin herramientas de pago y **sin consultas automáticas a Google** (ni resultados ni
   autocompletado).
   - Grupos de búsquedas para:
     - PC gamer nacional: por presupuesto, por juego, por GPU, "armar PC", componentes;
     - soporte en CDMX: reparación, mantenimiento, limpieza, formateo, laptops, armado, cerca de Plaza de la
       Tecnología, Centro.
   - Para cada grupo, la página destino: existente o nueva.
   - Plantillas programáticas viables con los datos que ya hay (equipos por presupuesto o uso, categoría × marca),
     con reglas para que no sean páginas delgadas.
7. **Google Merchant Center:** viabilidad de un feed de productos gratuito con los campos del catálogo (`gtin`,
   marca, precio, existencias, imagen, envío) y qué falta.
8. **Búsqueda con IA (GEO):**
   - qué hace al sitio citable por AI Overviews y ChatGPT;
   - si `llms.txt` vale la pena;
   - contenido de experiencia propia (E-E-A-T).

## Entrega
Escribe `sistema/docs/seo-auditoria.md`, en español de México y claro para el dueño, con:
- **resumen** con una calificación por área;
- **hallazgos con evidencia** (URL, qué está mal y por qué importa);
- **pendientes priorizados** por impacto y esfuerzo, agrupados en rondas propuestas (R33, R34, …), cada una con su
  objetivo y criterio de terminado;
- **lista para el dueño** de lo que se hace fuera del sitio:
  - Perfil de Negocio: categorías, servicios, fotos, publicaciones y reseñas (por ejemplo, el QR del ticket podría
    llevar a dejar reseña);
  - Search Console (enviar el sitemap, revisar la cobertura);
  - Merchant Center;
  - Bing Webmaster Tools;
  - consistencia de nombre, domicilio y teléfono.

## IMPORTANTE
- **No cambies código ni datos** en esta ronda: solo el documento y archivos en `/tmp/r32/`.
- No escribas en la base de desarrollo. Nada de secretos. No hagas commit.

## Terminado cuando
- Existe `sistema/docs/seo-auditoria.md` con todo lo anterior.
- Reportas las skills usadas, cuántas URL rastreaste y los 10 pendientes de mayor impacto.

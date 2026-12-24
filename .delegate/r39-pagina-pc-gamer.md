# Encargo R39: página principal "PC Gamer" (`/pc-gamer`) para posicionar en Google

## Objetivo
Una página pública, indexable y fuerte, que sea la punta de lanza para búsquedas como "pc gamer", "pc gamer cdmx",
"pc gamer armada", "computadora gamer" y "pc gamer México". El negocio vende PC gamer con **envío a todo México** y
tiene tienda física en **Plaza de la Tecnología, CDMX** (entrega en tienda). Debe convertir: ver equipos reales,
armar a la medida o pedir asesoría.

## Lee primero
- `sistema/docs/seo-auditoria.md`: secciones "PC gamer y componentes: todo México" (tabla de intenciones),
  reglas de calidad, datos estructurados, R39, y lo implementado en R33/R38 (canonical, sitemap, rendimiento).
- `sistema/AGENTS.md`, `CLAUDE.md` del repo (identidad gamer HUD obligatoria: vidrio oscuro, esquinas cortadas, rojo
  con brillo, Chakra Petch; extender el lenguaje de Arma tu PC, no inventar una dirección nueva).
- Skills de diseño en `/mnt/c/Users/tit/.claude/skills/`: `taste-skill`, `ui-ux-pro-max`, `storefront-best-practices`,
  `web-design-guidelines`, `seo`; capturas con `.claude/skills/playwright-cli/`.
- Rutas y vistas existentes: `routes/site.php`, `ShopController`, `SitemapController`, `app/Support/Seo.php`,
  `layouts/site.blade.php` (header/nav/footer), `site/shop/category.blade.php`, `site/shop/build.blade.php`,
  `site/partials/build-card.blade.php`, `site/partials/product-card.blade.php`, `components/product-image.blade.php`,
  `site/builder.blade.php`. Equipos existentes: `/tienda/pcs-armadas`, `/equipos/gamer-1080p`,
  `/equipos/gamer-1440p`, `/arma-tu-pc`, `/asesoria`, `/garantia`.

## Contenido (español de México, sin relleno)
- **Title** ≤ 60 caracteres, p. ej. "PC Gamer en CDMX · Armadas y a tu medida | Tech Computer". **Meta description**
  ≤ 155 caracteres que mencione envío a todo México y la tienda en CDMX. **H1**: "PC Gamer armadas y a tu medida".
- **Hero** con propuesta clara (equipos armados y probados, a tu medida, envío a todo México, tienda en Plaza de la
  Tecnología CDMX) y CTAs: "Ver PCs armadas" (`/tienda/pcs-armadas`), "Arma la tuya" (`/arma-tu-pc`), asesoría por
  WhatsApp (el enlace que ya usa el sitio).
- **Equipos disponibles:** equipos/PCs armadas **reales** publicados y visibles (mismas reglas de visibilidad del
  catálogo y del sitemap), con precio, piezas clave (CPU, GPU, RAM, almacenamiento) y disponibilidad. Máximo 8,
  enlace "Ver todas".
- **Por presupuesto:** rangos calculados de los equipos reales; muestra solo rangos que tengan equipos. Enlaza al
  listado con filtro de precio si existe; si no, a anclas dentro de la página. No crees páginas nuevas por monto.
- **Por resolución/uso:** tarjetas a `/equipos/gamer-1080p` y `/equipos/gamer-1440p` con una línea honesta de para
  qué sirve cada una. No publiques FPS.
- **Cómo compras:** pasos reales (eliges o armas → cotización con folio y PDF → confirmación → armado y pruebas →
  entrega en tienda o envío). Solo lo que el sistema ya hace.
- **Tienda en CDMX:** dirección, teléfono y mapa tomados de los ajustes/datos que ya usa el sitio (NAP idéntico al
  resto). Si falta un dato (p. ej. horario), omítelo; no lo inventes.
- **Preguntas frecuentes** (5–7), visibles, con respuestas basadas solo en lo que el sitio ya dice: envíos a todo
  México (costo y tiempo se confirman al cotizar), armar a la medida, recoger en tienda, garantía (enlace a
  `/garantia`), 1080p vs 1440p, asesoría.
- **Prohibido inventar:** precios de envío, envío gratis, plazos, años de garantía, "los mejores precios", reseñas,
  FPS o cualquier dato que no esté en el sistema.

## Técnico
1. Ruta `GET /pc-gamer` (Blade, layout del sitio), canonical con `Seo::url('/pc-gamer')`, index/follow, Open Graph.
2. **Datos estructurados** (JSON-LD): `CollectionPage` con `ItemList` de los equipos mostrados (url, nombre, imagen,
   `Offer` en MXN con disponibilidad real), `BreadcrumbList` (Inicio → PC Gamer) y `FAQPage` con las preguntas
   visibles. Referencia a la organización/tienda con el mismo `@id` que ya use el sitio, si existe.
3. **Enlazado interno:** "PC Gamer" en el menú principal del header (posición destacada) y en el footer; un enlace
   desde la portada; desde las fichas de PCs armadas/equipos ("Más PC gamer"); desde el texto del armador
   (`builder.blade.php`). Texto de anclas natural y variado.
4. **Sitemap:** incluir `/pc-gamer` con `lastmod` = última actualización de los equipos mostrados.
5. **Rendimiento:** sin JS pesado; imágenes con `x-product-image` y `srcset`; el LCP debe ser texto o la primera
   imagen ya optimizada; CLS ≈ 0. Mide con el método de R38 (móvil) y anota el resultado.
6. **Diseño:** identidad gamer HUD del sitio, responsiva (390 y 1440), accesible (contraste, foco, `alt`). Capturas
   en `/tmp/r39/`.

## Pruebas
- Feature: 200, title/H1/canonical/meta, JSON-LD válido (decodifica y tiene los tipos), solo equipos visibles, rangos
  sin equipos ocultos, `/pc-gamer` en el sitemap, enlace en el header.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.

## Entrega
- `sistema/docs/r39.md` con lo hecho, capturas y medición. Agrega en `docs/seo-auditoria.md` → "R39 implementada"
  con lo pendiente del dueño (Search Console: inspeccionar y pedir indexación de `/pc-gamer`; Perfil de Negocio:
  enlazar a la página; reseñas).

## No hagas
- No cambies la portada (salvo agregar el enlace) ni el hero. No crees páginas por monto, juego o estado.
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

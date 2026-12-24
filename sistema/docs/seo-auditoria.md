# R32 · Auditoría SEO de Tech Computer

Fecha: 10 de noviembre de 2026. Sitio: https://techcomputer.com.mx. Alcance: análisis, sin cambios de código ni datos.

## Resumen para el dueño

La oportunidad está en vender PC gamer y componentes a todo México y captar reparaciones en CDMX. Hoy el sitio permite consultar productos, cotizar y encontrar el local, pero todavía le falta explicar la venta nacional, diferenciar sus fichas y describir formalmente el negocio. Conviene corregir descubrimiento y calidad antes de publicar cientos de páginas nuevas.

Las siguientes calificaciones son un juicio editorial de preparación, sobre cinco; no son puntajes de Google ni pronósticos de posiciones.

| Área                          |     Calificación | Diagnóstico                                                                                                               |
| ----------------------------- | ---------------: | ------------------------------------------------------------------------------------------------------------------------- |
| Rastreo e indexación          |              2/5 | Sitemap accesible; duplicidad con www, paginación y filtros sin política suficiente.                                      |
| Títulos, contenido y catálogo |              2/5 | Metadatos presentes; muchas fichas incompletas y nombres repetidos.                                                       |
| Datos estructurados           |              2/5 | Product/Offer básicos; faltan identidad del negocio, rutas y servicio local.                                              |
| SEO local                     |              2/5 | Domicilio y WhatsApp visibles; faltan horario, entidad local y evidencia del taller.                                      |
| PC gamer nacional             |              2/5 | Configurador y equipos existentes; envío nacional poco explicado y sin páginas por intención.                             |
| Velocidad móvil               | 2/5, provisional | Laboratorio restringido: inicio/armador con ejecución elevada; saltos en categoría/armador. Requiere contraste con campo. |
| Merchant Center               |              1/5 | Hay precio y stock, pero falta comprobar un proceso de compra elegible y políticas.                                       |
| Búsqueda con IA               |              2/5 | HTML consultable; falta experiencia propia, precisión comercial y fuentes identificables.                                 |

**Decisión recomendada:** primero resolver controles de indexación, calidad mínima de fichas y páginas comerciales confiables; después ampliar búsquedas gamer y de servicio. No poner `noindex` a todo el catálogo ni prometer resultados por añadir JSON-LD.

## Método, evidencia y límites

- Skill usada: `/mnt/c/Users/tit/.claude/skills/seo/SKILL.md` (Addy Osmani / web-quality-skills), incluido `references/STRUCTURED-DATA.md`. No estaban instaladas `seo-audit`, `schema`, `programmatic-seo` ni `ai-seo` en el directorio solicitado.
- Rastreo HTTP de muestra: agente `TechComputer-SEO-Audit`, solicitudes secuenciales, separadas al menos 1.1 segundos. Muestreo de todas las categorías y equipos del sitemap, páginas informativas, variantes técnicas y productos distribuidos a intervalos por el sitemap. No es un muestreo aleatorio ni permite extrapolar porcentajes con confianza estadística.
- Sin envíos de formularios, cotizaciones ni acciones de carrito. Las consultas GET de búsqueda y filtros se abrieron como URL, sin enviar formularios. No hubo consultas a resultados ni autocompletado de Google, ni herramientas de pago.
- Código revisado: layout Blade público, vistas por tipo, controladores Shop/Builder/Sitemap, modelos Product/Build, rutas públicas y extracción de identificadores Icecat. El código local y la producción presentan diferencias; se identifican expresamente.
- Catálogo local: consulta directa SQLite con `mode=ro` y `PRAGMA query_only=on`, sin arrancar Laravel ni ejecutar escrituras. Solo se guardaron agregados y ejemplos de nombres públicos. La coincidencia del número de publicados con el sitemap no prueba igualdad de todos los campos.
- Evidencia reproducible en `/tmp/r32/`: `crawl.mjs`, `crawl.json`, `html/`, `sitemap.xml`, `sitemap-urls.json`, `supplement.json`, `summary.json`, `catalog-local.json`, reportes `lh-*.json/html` y scripts de medición. Los HTML son capturas de esta fecha; `/tmp` es temporal.
- Sin acceso a Search Console, Perfil de Negocio, Merchant Center, analítica ni logs de producción. No se verificó indexación real, consultas, ventas orgánicas, Core Web Vitals de campo ni posición del Perfil. Las acciones de esas cuentas quedan para el dueño.

## Rastreo, indexación y enlaces

### Resultado de la muestra HTTP

Se revisaron **158 URL distintas**: 150 del rastreo principal y ocho comprobaciones adicionales, además de descargar el sitemap completo. Hubo 150 respuestas 200 (149 HTML y `robots.txt`), cuatro 301 y cuatro 404; **ningún 5xx**. Los 404 fueron los tres errores deliberados y `/llms.txt`. No se encontraron enlaces rotos comprobados en las páginas muestreadas; no se probaron todos sus enlaces de destino ni las 3,737 URL del sitemap.

En los 149 HTML 200 hay título, descripción, `lang="es-MX"` y un h1. Se marcaron 80 títulos de más de 60 caracteres y 15 descripciones de más de 160 para revisión editorial. Las 79 fichas de producto muestreadas tienen títulos distintos entre sí. Las duplicaciones observadas incluyen inicio/www, variantes de categoría y descripciones genéricas de condición; detalles completos en `summary.json`.

La profundidad comprobada de nueve productos de la muestra es de uno a tres clics (uno a un clic, tres a dos y cinco a tres). Los otros 70 productos no se alcanzaron en el grafo parcial. Gamer 1080p, Gamer 1440p y Estación creativa están a un clic; Oficina y escuela, a dos. Se encontraron enlaces hacia 482 URL del sitemap contando la raíz, pero **3,255 no aparecieron en ese grafo parcial**: no son 3,255 huérfanas demostradas.

Ejemplos reproducibles:

| URL / evidencia                          | Hallazgo                                                              | Por qué importa                                                                |
| ---------------------------------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `/tienda/componentes?page=2` y `?page=3` | 200, páginas 2 y 3 de 51; ambas canonicalizan a `/tienda/componentes` | Se desdibuja la identidad de listados con productos diferentes.                |
| `/tienda/componentes?page=99999`         | 200 con “Sin coincidencias”                                           | Página imposible tratada como válida; corregir a 404.                          |
| `/tienda/componentes?marca=asus`         | 200, seis páginas, canonical de categoría general y sin noindex       | Selección distinta sin política explícita; riesgo de combinaciones duplicadas. |
| `/tienda/componentes?min=99999999`       | 200, cero coincidencias y sin noindex                                 | Evitar indexación de filtros vacíos.                                           |
| `/tienda/papel`                          | 200 indexable, sin enlaces a productos                                | Revisar si tiene utilidad editorial; no indexar una página vacía por defecto.  |
| `/buscar?q=rtx`                          | 200 con noindex                                                       | Control positivo; conservarlo.                                                 |

### Sitemap y robots

El sitemap público contiene **3,737 URL únicas**: 3,681 productos, 46 categorías, cuatro equipos y seis páginas principales. No contiene búsquedas, carrito, acceso del personal, cotizaciones ni parámetros. Su tamaño está muy por debajo del límite que obliga a dividirlo: no hace falta un índice de sitemaps por volumen actual.

Hay `lastmod` en 3,731 URL; falta en las seis páginas principales. No es obligatorio, pero conviene calcularlo también para contenido editorial. Los timestamps de categorías/productos/equipos vienen de `updated_at`: una actualización de foto o relaciones puede no tocar el padre, mientras cambios administrativos irrelevantes pueden actualizarlo. Debe representar cambios importantes visibles. Revisar especialmente el enriquecimiento de R30 y los cambios de piezas/precio de un equipo. No sustituirlo por la fecha de cada visita.

**Diferencia de producción:** https://techcomputer.com.mx/robots.txt devuelve:

```text
User-agent: *
Disallow:
```

No anuncia el sitemap ni restringe rutas operativas. En cambio, `app/Http/Controllers/Site/SitemapController.php` genera restricciones para `/admin`, `/cotizacion/` y `/carrito`, además de `Sitemap:`. Revisar primero si un archivo físico `public/robots.txt` está tomando precedencia o si el despliegue está desactualizado; esta es una hipótesis, no un diagnóstico del servidor.

Mantener abiertas páginas y recursos necesarios para renderizar. Excluir áreas privadas del sitemap y controlar su acceso. Para buscador, seguimiento y otras páginas públicas sin valor de búsqueda, usar `noindex` rastreable. `robots.txt` no protege información ni garantiza desindexar: si bloquea la visita, el buscador no puede leer `noindex`. Añadir la URL absoluta del sitemap al archivo que realmente se sirve.

En el código, el sitemap filtra productos por `is_published`, pero no verifica categoría visible ni calidad mínima. `ShopController::published()` sí exige categoría visible; `product()` permite abrir un publicado de una categoría oculta. Hoy el agregado local no muestra diferencia entre publicados y publicados con categoría visible, pero existe una inconsistencia futura. Alinear reglas de ficha, listado y sitemap.

### Host, protocolo y barra final

| URL solicitada                                  | Resultado observado                      | Acción                                     |
| ----------------------------------------------- | ---------------------------------------- | ------------------------------------------ |
| `http://techcomputer.com.mx/`                   | 301 a `https://techcomputer.com.mx/`     | Correcto.                                  |
| `http://www.techcomputer.com.mx/`               | 301 a `https://www.techcomputer.com.mx/` | Aún conserva www.                          |
| `https://www.techcomputer.com.mx/`              | 200, copia del inicio                    | Redirigir permanentemente al host sin www. |
| `https://techcomputer.com.mx/tienda/`           | 301 a `/tienda`                          | Correcto.                                  |
| `https://techcomputer.com.mx/servicio-tecnico/` | 301 a `/servicio-tecnico`                | Correcto.                                  |

Aplicar una sola redirección permanente al destino HTTPS sin www cuando sea posible, conservando ruta y consulta. Probar también categorías y productos, no únicamente la raíz. El layout usa `url()->current()` y puede generar identidad/canonical dependiente del host; fijar coherencia entre host, enlaces, sitemap, canonical y `og:url`. La barra de la raíz es normal; no es un problema por sí sola.

### Parámetros, paginación y errores

El layout elimina todos los parámetros del canonical. Esto funciona para variantes de presentación equivalentes, pero falla para `?page=2`: contiene otros productos y debería tener canonical propio. La skill incluye un ejemplo permisivo de canonical a la primera página; para esta auditoría prevalece la [guía específica de Google de paginación](https://developers.google.com/search/docs/specialty/ecommerce/pagination-and-incremental-page-loading), que indica identidad independiente para cada página.

El parcial `site/partials/pager.blade.php` ofrece enlaces HTML Anterior/Siguiente; es positivo que no dependa de hacer scroll ni pulsar JavaScript. Solo avanzar de una página en una crea, sin embargo, cadenas largas. `rel=next/prev` puede ayudar a otros consumidores; Google ya no lo usa como señal de paginación.

| Familia                                   | Política propuesta                                                                                                                                                                                     |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Categoría base                            | 200 indexable, canonical propio.                                                                                                                                                                       |
| Paginación válida                         | 200 indexable, canonical con `?page=N`, título con número; enlaces HTML a páginas y productos. No canonicalizar toda la serie a la primera.                                                            |
| `orden`, modo visual y campañas           | Canonical a la versión equivalente sin el parámetro; limpiar parámetros en enlaces persistentes.                                                                                                       |
| Marca/precio/existencia y combinaciones   | Evitar expansión combinatoria. Filtros útiles para usuarios, normalmente `noindex,follow`, fuera del sitemap, con identidad consistente. No bloquear antes de que el buscador pueda leer la directiva. |
| Categoría × marca aprobada editorialmente | Página estable indexable con canonical propio, contenido y selección realmente diferenciados.                                                                                                          |
| `/buscar` y `/buscar?q=rtx`               | Ya presentan `noindex`; mantener fuera del sitemap.                                                                                                                                                    |
| Página numérica fuera de rango            | 404 auténtico, sin inventar contenido ni redirigir todo al inicio.                                                                                                                                     |
| Filtro válido sin resultados              | Mensaje útil y `noindex`, sin incorporarlo al sitemap.                                                                                                                                                 |

Los tres errores solicitados deliberadamente (`/r32-no-existe`, `/producto/r32-no-existe`, `/tienda/r32-no-existe`) devolvieron 404 auténtico. No confundirlos con enlaces rotos encontrados. Las categorías sin resultados y páginas fuera de rango pueden devolver 200: se parecen a páginas válidas para el rastreador, consumen visitas y pueden clasificarse como soft 404.

### Profundidad y páginas sin enlaces

Los productos cuentan con enlaces HTML desde categorías, recomendaciones y carruseles; los equipos tienen fichas enlazables y vínculos hacia el configurador. Eso es una buena base.

La profundidad se calcula desde el inicio siguiendo exclusivamente enlaces encontrados en las páginas descargadas, sin usar el sitemap como si fuera un clic. Una URL no alcanzada en esta muestra **no es una página huérfana comprobada**: faltan páginas intermedias de categorías y recomendaciones. Para demostrar orfandad se necesita cruzar un rastreo completo autorizado con sitemap, exportación de URL publicadas y, de ser posible, logs/Search Console.

Priorizar acceso a GPU, procesadores y equipos gamer desde el inicio; mantener productos importantes a dos o tres clics. Incorporar paginación numerada acotada y subcategorías útiles cuando un listado exija decenas de avances. No poner miles de enlaces en el pie. El sitemap complementa los enlaces; no los sustituye.

## Metadatos, encabezados, imágenes y revisión del código

`resources/views/layouts/site.blade.php` ya define `lang="es-MX"`, viewport, title, description, canonical, Open Graph (`es_MX`, nombre, URL, imagen) y `twitter:card=summary_large_image`. Son aciertos. Que no existan etiquetas Twitter duplicando todas las propiedades OG no es por sí solo un error: conviene validar la previsualización y usar una imagen de compartir adecuada. El logo como imagen de respaldo no siempre llena bien una tarjeta panorámica; no tiene que ser la foto del producto.

Los límites de 60 caracteres para títulos y 160 para descripciones se usan aquí como alertas editoriales, no como requisitos de Google. Evitar recortar nombres técnicos arbitrariamente: poner primero tipo, marca, modelo y diferencia útil. Google puede reescribir título y fragmento.

| Tipo / archivos revisados                         | Lo que existe                                                                                | Lo que falta o conviene corregir                                                                                                                                                                                                                                        |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Inicio: `site/pages/home.blade.php`               | Meta propio, h1, categorías, destacados, equipos y contacto                                  | El título es largo (83 caracteres); la descripción tiene 191. El h1 es de campaña. Explicar PC gamer, venta nacional y propuesta concreta en texto visible; separar claramente servicio local. No dar por confirmada una tarifa nacional.                               |
| Categoría: `site/shop/category.blade.php`         | Título/nombre, descripción de respaldo, filtros y ruta visual                                | Introducción útil por categoría, canonical de página, control de filtros, BreadcrumbList y jerarquía de tarjetas.                                                                                                                                                       |
| Producto: `site/shop/product.blade.php`           | Product/Offer, galería, precio MXN con IVA, stock, recomendaciones y descripción condicional | GTIN verificado, envío/devoluciones, breadcrumbs estructurados, meta comercial específica y contenido suficiente. `$fullName` antepone marca aunque el nombre ya la incluya: revisar repeticiones.                                                                      |
| Equipo: `site/shop/build.blade.php`               | Product/Offer, piezas, total calculado y enlace a personalizar                               | BreadcrumbList, marca propia si corresponde, foto real del armado, SKU estable, `og:type=product` y disponibilidad más precisa. `low` se transforma en BackOrder aunque las piezas llegan mañana: no equiparar automáticamente stock de proveedor con pedido pendiente. |
| Arma tu PC: `site/builder.blade.php`              | Título, descripción, h1 oculto y catálogo JSON para Vue                                      | Presentación HTML útil antes del configurador: proceso, compatibilidad, envío, ejemplos y enlaces a equipos. El JSON de catálogo no es contenido editorial visible. No marcar una configuración vacía como Product con precio inventado.                                |
| Servicio: `site/pages/servicio-tecnico.blade.php` | Mantenimiento, reparación, mejoras y proceso                                                 | CDMX/Centro/Plaza en título y h1 de manera natural, condiciones de diagnóstico, tiempos orientativos verificables, fotos reales, casos y Service. No ofrecer alcance nacional de reparación.                                                                            |
| Asesoría: `site/pages/asesoria.blade.php`         | Usos y preguntas frecuentes                                                                  | H1 descriptivo, responsable técnico, fecha de revisión y pruebas reales. Vincular a selecciones vigentes; las FAQ no prometen un resultado enriquecido para una tienda.                                                                                                 |
| Contacto: `site/pages/contacto.blade.php`         | Domicilio completo, teléfono, correo y mapa                                                  | Horario visible, pin del negocio/local, instrucciones de entrada y ComputerStore. Los datos están escritos directamente en esta vista mientras el footer toma `setting()`: pueden divergir.                                                                             |
| Rutas: `routes/site.php`                          | URL legibles y separadas por propósito                                                       | Política para `/estado`, `/garantia`, `/venta/{token}`, acceso interno y endpoints JSON: no deben ser destinos de búsqueda. Verificar directivas/encabezados sin rastrear tokens ni información privada.                                                                |

En contacto se salta de h1 a h3 en “Pago por transferencia”. Las tarjetas de categoría usan h3 aunque no siempre existe un h2 que las agrupe. Corregir la estructura semántica; no hace falta convertir cada rótulo decorativo en encabezado. Los h1 “Tu siguiente mejora”, “Reparamos tu PC”, “Elige bien. Arma mejor” y “Visítanos en la plaza” pueden describir mejor el tema y la ubicación sin perder personalidad.

Las imágenes de ficha llevan alt del producto y dimensiones 800×800; las secundarias son lazy y la primera no. Las tarjetas usan alt vacío dentro de enlaces visuales `aria-hidden`, con el nombre enlazado al lado: no es automáticamente una falta de accesibilidad. Para visibilidad en búsqueda de imágenes conviene revisar su semántica en conjunto, sin repetir nombres innecesariamente a lectores de pantalla. Las imágenes decorativas deben conservar alt vacío.

En los HTML descargados se contaron **2,676 apariciones de imágenes** (704 valores de `src` distintos, incluyendo elementos sin fuente inicial): 1,368 WebP, 1,290 PNG y 18 sin fuente/extensión en el HTML inicial. Ninguna carece de atributo alt; 2,279 tienen alt vacío, con el contexto decorativo/de tarjetas explicado arriba. Hay 22 apariciones sin dimensiones HTML y 2,486 con `loading="lazy"`. Son apariciones repetidas entre páginas, no 2,676 archivos únicos. La presencia de WebP no garantiza que su resolución o peso sean adecuados.

No se debe asumir que `width="800"` significa que el archivo pesa poco o mide 800 píxeles reales. Medir los archivos, servir variantes con `srcset`/`sizes`, comprimir y reservar espacio. No aplicar lazy a la imagen LCP; sí a las de debajo del primer pantallazo. R30 resuelve cobertura de fotos; una ronda posterior debe resolver peso y presentación. El CSS y JS comunes importan galerías, banners y otras funciones en todas las páginas; evaluar carga por necesidad con las trazas, no quitar dependencias a ciegas.

## Datos estructurados: validación real y propuesta

La validación de esta ronda consiste en extraer y parsear el JSON-LD del HTML real y contrastar campos, tipos y coherencia con las guías de Google. **No se ejecutó el Rich Results Test remoto ni Schema Markup Validator**; tampoco se confirmó aceptación en Search Console. Son verificaciones posteriores necesarias, no resultados que se puedan dar por aprobados con un parseo JSON.

En las 79 fichas de producto muestreadas aparece Product/Offer con precio público positivo, moneda MXN y disponibilidad. El JSON parsea; **61 omiten `image` y 54 omiten `description`**. Todos omiten `gtin`, `shippingDetails` y `hasMerchantReturnPolicy`. La marca se incluye solo cuando existe en catálogo. Los cuatro equipos también tienen Product/Offer; no tienen marca ni identificador propio en el marcado actual. Las páginas principales y categorías no incluyen JSON-LD.

Ejemplo real positivo: [Linksys LAPAC1300CW](https://techcomputer.com.mx/producto/access-point-linksys-ac1300-mu-mimo-867mbps-24-5ghz-lapac1300cw) declara seis imágenes, marca Linksys, precio `2542.82 MXN`, SKU y `InStock`. El SKU es un candidato a identificador comercial, pero no se debe copiar a GTIN sin validar longitud, dígito verificador e identidad del fabricante.

Ejemplo a revisar: [Gamer 1080p](https://techcomputer.com.mx/equipos/gamer-1080p) declara `BackOrder` y usa como imagen una foto de componente. El código toma como respaldo la primera pieza con foto. Una foto de una pieza no representa fielmente una computadora completa: usar foto del equipo vendido. Confirmar además que la configuración se puede entregar completa y que su total incluye todos los conceptos ofrecidos.

| Tipo                    | Resultado actual                                              | Requisito y decisión                                                                                                                                                                                                        |
| ----------------------- | ------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Product/Offer           | Presente en fichas y equipos                                  | Separar elegibilidad de fragmentos de producto de experiencias de comerciante. Un Product con nombre y oferta puede cumplir el mínimo de fragmento; una ficha sin foto incumple el mínimo de imagen para merchant listings. |
| Precio/moneda           | MXN, dos decimales, incluye IVA                               | Conservar el precio final visible. No dividir entre 1.16 para el marcado o feed. No usar cero como “Cotizar”.                                                                                                               |
| Disponibilidad          | InStock/OutOfStock en productos; InStock/BackOrder en equipos | Derivar de la capacidad real de surtir. Stock de proveedor no es existencia física ni promesa de entrega nacional al día siguiente.                                                                                         |
| Brand/GTIN              | Brand condicional; GTIN ausente                               | Marca real; GTIN8/12/13/14 solo si está verificado. No inventar GTIN para armados propios ni usar SKU interno como MPN del fabricante.                                                                                      |
| Image                   | Ausente en gran parte de la muestra                           | Foto real, accesible y representativa; sin logo como sustituto ni foto aislada de componente para una PC completa.                                                                                                          |
| ShippingDetails/returns | Ausentes                                                      | Añadir cuando haya cobertura, tarifas, tiempos y política real publicada. Son mejoras de información comercial; no todos sus campos son requisitos para cualquier resultado de producto.                                    |
| BreadcrumbList          | Ausente en todos los tipos revisados                          | Añadir junto a la ruta visible de categorías, productos y equipos.                                                                                                                                                          |
| Organization/WebSite    | Ausentes                                                      | Identidad estable del negocio y del sitio, con `@id` reutilizados.                                                                                                                                                          |
| ComputerStore           | Ausente                                                       | Nombre, domicilio, teléfono, URL; confirmar geo, código postal y horarios antes de agregarlos. ComputerStore ya es un subtipo de Organization/LocalBusiness.                                                                |
| Service                 | Ausente en servicio técnico                                   | Provider = negocio; área atendida CDMX y condiciones reales visibles. Service no tiene un resultado enriquecido general propio de Google.                                                                                   |

Referencias: [fragmentos Product](https://developers.google.com/search/docs/appearance/structured-data/product-snippet), [merchant listings](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing), [Organization](https://developers.google.com/search/docs/appearance/structured-data/organization), [LocalBusiness](https://developers.google.com/search/docs/appearance/structured-data/local-business) y [BreadcrumbList](https://developers.google.com/search/docs/appearance/structured-data/breadcrumb). La información debe coincidir con lo visible; no añadir estrellas inventadas ni calificaciones del propio Perfil como reseñas propias del negocio.

### Grafo propuesto por tipo de página

Un mismo negocio debe conservar el mismo `@id` en todas sus páginas. La siguiente base es JSON válido y usa datos públicos observados; debe unificarse con `setting()` antes de implementarse. No incluye horario, coordenadas o código postal porque no se comprobaron.

```json
{
    "@context": "https://schema.org",
    "@graph": [
        {
            "@type": ["Organization", "ComputerStore"],
            "@id": "https://techcomputer.com.mx/#business",
            "name": "Tech Computer",
            "legalName": "Tech Computer ATS SA de CV",
            "url": "https://techcomputer.com.mx/",
            "telephone": "+525549114435",
            "logo": "https://techcomputer.com.mx/img/ats-computer.png",
            "address": {
                "@type": "PostalAddress",
                "streetAddress": "República de Uruguay 9, entrada 1, planta baja, locales 64 y 60",
                "addressLocality": "Ciudad de México",
                "addressRegion": "Ciudad de México",
                "addressCountry": "MX"
            }
        },
        {
            "@type": "WebSite",
            "@id": "https://techcomputer.com.mx/#website",
            "url": "https://techcomputer.com.mx/",
            "name": "Tech Computer",
            "inLanguage": "es-MX",
            "publisher": { "@id": "https://techcomputer.com.mx/#business" }
        }
    ]
}
```

En contacto/inicio, completar el nodo del negocio con `image` de fachada/local y, una vez comprobados, `geo` (`GeoCoordinates` con latitude y longitude numéricas del pin real), `postalCode` y `openingHoursSpecification`: una entrada por grupo de días con `dayOfWeek` de Schema.org, `opens` y `closes` en `HH:MM`, más excepciones festivas. No inferir el horario de la plaza, ni usar coordenadas del centro de CDMX. Añadir `sameAs` únicamente con perfiles oficiales confirmados. No se propone SearchAction para perseguir el cuadro de búsqueda de sitelinks, una función retirada por Google.

Propuesta para completar los campos locales una vez confirmados (plantilla, no valores ya medidos):

```js
business.geo = {
    '@type': 'GeoCoordinates',
    latitude: confirmed.latitude,
    longitude: confirmed.longitude,
};
business.address.postalCode = confirmed.postalCode;
business.image = confirmed.storefrontImageUrls;
business.openingHoursSpecification = confirmed.schedule.map((period) => ({
    '@type': 'OpeningHoursSpecification',
    dayOfWeek: period.schemaDays,
    opens: period.opens,
    closes: period.closes,
}));
```

`latitude`/`longitude` deben ser números del pin comprobado; `schemaDays` contiene URL como `https://schema.org/Monday`, y las horas son `HH:MM`. Publicar también esos horarios en contacto. No emitir este bloque con datos vacíos o de ejemplo.

| Página           | Nodos que debería emitir                                                                                                                                                                                      |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Inicio           | Base anterior + WebPage (`#webpage`) con `isPartOf: #website`, `about: #business`.                                                                                                                            |
| Tienda/categoría | CollectionPage + BreadcrumbList + ItemList de los productos realmente visibles en esa página. Cada ListItem con posición y URL; no un Product/Offer global para toda la categoría.                            |
| Producto         | WebPage con `mainEntity: URL#product`, Product/Offer y BreadcrumbList.                                                                                                                                        |
| Equipo armado    | Igual a producto, identidad y SKU propios, piezas descritas en contenido, precio del equipo y foto completa. Marca Tech Computer solo si realmente es el fabricante/ensamblador comercial. Sin GTIN ficticio. |
| Arma tu PC       | WebPage con nombre “Arma tu PC gamer”, descripción e `isPartOf`; BreadcrumbList. No Product con precio mínimo de una pieza ni catálogo entero presentado como un único equipo.                                |
| Servicio técnico | WebPage con mainEntity Service (ejemplo siguiente), BreadcrumbList y referencia al ComputerStore.                                                                                                             |
| Asesoría         | WebPage + BreadcrumbList; un Article solo si se convierte en guía editorial con autor, fechas y contenido que lo justifique.                                                                                  |
| Contacto         | ContactPage con `about: #business`, negocio completo y BreadcrumbList.                                                                                                                                        |

Ejemplo de servicio, sin ampliar el área atendida:

```json
{
    "@context": "https://schema.org",
    "@type": "Service",
    "@id": "https://techcomputer.com.mx/servicio-tecnico#service",
    "url": "https://techcomputer.com.mx/servicio-tecnico",
    "name": "Servicio técnico de computadoras en CDMX",
    "serviceType": "Diagnóstico, mantenimiento, reparación y actualización de computadoras",
    "provider": { "@id": "https://techcomputer.com.mx/#business" },
    "areaServed": { "@type": "City", "name": "Ciudad de México" }
}
```

Ejemplo de ruta, ajustando cada nombre/URL a la ruta visible:

```json
{
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    "itemListElement": [
        {
            "@type": "ListItem",
            "position": 1,
            "name": "Inicio",
            "item": "https://techcomputer.com.mx/"
        },
        {
            "@type": "ListItem",
            "position": 2,
            "name": "Tienda",
            "item": "https://techcomputer.com.mx/tienda"
        },
        {
            "@type": "ListItem",
            "position": 3,
            "name": "Redes",
            "item": "https://techcomputer.com.mx/tienda/redes"
        }
    ]
}
```

### Plantilla de Product/Offer con envío y devolución

Para evitar publicar tarifas, plazos o devoluciones inventadas, esta propuesta es una **plantilla de generación**, no un bloque listo para pegar en producción. `p` representa el producto y `policy` datos comerciales aprobados y visibles. El resultado se serializa a JSON-LD en Blade; no requiere ejecutar JavaScript en el cliente ni cambiar el stack. No se instala nada en R32.

```js
const product = {
    '@context': 'https://schema.org',
    '@type': 'Product',
    '@id': p.url + '#product',
    url: p.url,
    name: p.name,
    sku: p.sku,
    description: p.description,
    image: p.realImageUrls,
    ...(p.brand ? { brand: { '@type': 'Brand', name: p.brand } } : {}),
    ...(p.verifiedGtin ? { [p.verifiedGtinProperty]: p.verifiedGtin } : {}),
    ...(p.verifiedMpn ? { mpn: p.verifiedMpn } : {}),
    offers: {
        '@type': 'Offer',
        url: p.url,
        priceCurrency: 'MXN',
        price: p.finalPriceWithVat.toFixed(2),
        availability: p.schemaAvailability,
        itemCondition: p.schemaCondition,
        seller: { '@id': 'https://techcomputer.com.mx/#business' },
        shippingDetails: {
            '@type': 'OfferShippingDetails',
            shippingDestination: {
                '@type': 'DefinedRegion',
                addressCountry: 'MX',
            },
            shippingRate: {
                '@type': 'MonetaryAmount',
                value: policy.shippingMxn,
                currency: 'MXN',
            },
            deliveryTime: {
                '@type': 'ShippingDeliveryTime',
                handlingTime: {
                    '@type': 'QuantitativeValue',
                    minValue: policy.handlingMinDays,
                    maxValue: policy.handlingMaxDays,
                    unitCode: 'DAY',
                },
                transitTime: {
                    '@type': 'QuantitativeValue',
                    minValue: policy.transitMinDays,
                    maxValue: policy.transitMaxDays,
                    unitCode: 'DAY',
                },
            },
        },
        hasMerchantReturnPolicy: {
            '@type': 'MerchantReturnPolicy',
            applicableCountry: 'MX',
            returnPolicyCategory:
                'https://schema.org/MerchantReturnFiniteReturnWindow',
            merchantReturnDays: policy.returnDays,
            returnMethod: policy.schemaReturnMethod,
            returnFees: policy.schemaReturnFees,
            merchantReturnLink: policy.returnsAbsoluteUrl,
        },
    },
};
```

Esta rama supone una devolución con plazo finito: usarla solo si corresponde. `returnDays` es entero; los días de entrega son enteros no negativos con mínimo ≤ máximo; tarifas son números reales ≥ 0. `schemaReturnMethod` debe ser una enumeración válida, por ejemplo ReturnByMail/ReturnInStore según la política; `schemaReturnFees` puede ser FreeReturn, ReturnFeesCustomerResponsibility o ReturnShippingFees, con el monto adicional cuando aplique. Si la política no permite devoluciones comerciales o no tiene límite, usar su enumeración correspondiente y no inventar días. La garantía por defecto no equivale a devolución comercial; la política debe revisarse aparte antes de publicarse.

Estructura de referencia: [OfferShippingDetails](https://schema.org/OfferShippingDetails), [MerchantReturnPolicy](https://schema.org/MerchantReturnPolicy) y [Service](https://schema.org/Service).

Si la tarifa depende de código postal, peso o valor, generar varias regiones/reglas comprobadas o configurar los servicios de envío en Merchant Center y emitir únicamente información soportada y veraz. No declarar envío gratis nacional con `0` para llenar el campo. Agregar plazos específicos para equipos armados. `schemaCondition` debe distinguir nuevo, usado y reacondicionado; “caja abierta” no siempre significa reacondicionado.

Si no hay precio público, omitir Offer; sin oferta ni reseña válida no se cumple el mínimo de fragmento Product. Si falta foto, mantener un Product descriptivo puede ser semánticamente válido, pero no anunciar cumplimiento de merchant listings. Nunca usar cero ni el logo como sustituto. No agregar `priceValidUntil` con una fecha arbitraria.

## Velocidad móvil: cinco páginas, una a la vez

Se completó Lighthouse **13.6.0**, con Chromium de Playwright **157.0.0.0**, viewport móvil 412×823, DPR 1.75, simulación de CPU ×4 y perfil de red móvil predeterminado (RTT 150 ms, 1,638.4 Kbit/s). Cada corrida abrió un perfil nuevo y cerró el navegador antes de la siguiente. Se bloquearon acciones distintas de GET, endpoints de carrito/cotización y mapas embebidos. Se usó el agente genérico solicitado. Para lanzar Chromium faltaban bibliotecas NSPR/NSS/ALSA; se descargaron/extrajeron solo en `/tmp/r32/`, sin instalar paquetes en el sistema.

**Límite importante:** hubo una cola de cortesía para espaciar recursos del propio sitio, además del throttling de Lighthouse. Es un laboratorio no convencional: cambia el orden/tiempo de recursos y la ventana de animación. Chromium virtualizado puede ejecutar WebGL por software. Los resultados no representan la mediana de un celular real ni se comparan directamente con PageSpeed Insights. Se conservan los puntajes y métricas reportados por Lighthouse, sin corregirlos a mano. Solo hubo una corrida por página; no se midió un percentil de usuarios. Las etapas observadas en la traza y los tiempos simulados no deben sumarse como si fueran la misma medición.

| Página medida                                                                                                               | Lighthouse rendimiento / SEO | LCP simulado |   CLS | TBT simulado | INP estimado de laboratorio* |
| --------------------------------------------------------------------------------------------------------------------------- | ---------------------------: | -----------: | ----: | -----------: | ---------------------------: |
| [Inicio](https://techcomputer.com.mx/)                                                                                      |                     59 / 100 |       1.62 s | 0.000 |    53,427 ms |                       144 ms |
| [PCs armadas](https://techcomputer.com.mx/tienda/pcs-armadas)                                                               |                     78 / 100 |       1.62 s | 0.314 |         0 ms |                        32 ms |
| [Linksys LAPAC1300CW](https://techcomputer.com.mx/producto/access-point-linksys-ac1300-mu-mimo-867mbps-24-5ghz-lapac1300cw) |                     84 / 100 |       3.79 s | 0.000 |         0 ms |                        32 ms |
| [Arma tu PC](https://techcomputer.com.mx/arma-tu-pc)                                                                        |                     22 / 100 |       3.97 s | 0.801 |    13,521 ms |                        88 ms |
| [Servicio técnico](https://techcomputer.com.mx/servicio-tecnico)                                                            |                     98 / 100 |       1.62 s | 0.000 |         0 ms |                        32 ms |

\* Para atender la estimación de INP se hizo una visita independiente por página, también con navegador nuevo, móvil y CPU ×4. Se abrieron/cerraron tres veces los controles del menú, después de cargar; se tomó la duración máxima de eventos con `interactionId` distinto de cero usando Event Timing (resolución de 8 ms). Es una estimación **solo de esas tres interacciones**, no el INP de sesión completa, ni p75, ni una medición del armador seleccionando piezas. No incluye formularios ni carrito. El menú después de cargar puede responder bien aunque durante la carga exista bloqueo severo. Archivos `interactions-*.json`, capturas `mobile-*.png` y registro de solicitudes en `/tmp/r32/`.

Lighthouse de navegación no mide INP por sí solo: TBT sirve como señal de bloqueo, no como conversión matemática a INP. Su métrica histórica Max Potential FID tampoco es INP. Ver [INP](https://web.dev/articles/inp), [TBT](https://web.dev/articles/tbt) y [Web Vitals](https://web.dev/articles/vitals).

### Causas verificadas y acciones

| Página    | Evidencia del reporte                                                                                                                                                                                                                               | Acción propuesta                                                                                                                                                                                                                 |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Inicio    | 2,107 KiB transferidos en 67 recursos; TBT muy alto en este entorno. `OutputPass-HCLupcAd.js` pesa unos 216 KB transferidos/617 KB descomprimidos y concentra trabajo de CPU/renderizado. Lighthouse estima 1,404 KiB evitables en imágenes.        | Perfilar animación/3D y sus límites en móvil, pausar fuera de pantalla y ofrecer representación ligera. Generar tamaños de imagen adecuados; no atribuir todo el bloqueo únicamente al tiempo de descarga.                       |
| Categoría | CLS 0.314; se desplaza `section[aria-label="Productos"]`. La traza señala un elemento de imagen relacionado, aunque el snippet de logo sí tiene width/height.                                                                                       | Revisar dimensiones efectivas en CSS, fuentes y aparición de filtros/listado antes de cambiar atributos. Conservar espacio estable. La atribución de Lighthouse es una pista, no prueba de una única causa.                      |
| Producto  | LCP 3.79 s; la traza termina señalando la segunda imagen, `loading="lazy"`, de una galería con autoplay.                                                                                                                                            | Impedir que la rotación durante la carga retrase el LCP; priorizar foto principal y servir tamaños adecuados. No hacer eager de todas las fotos.                                                                                 |
| Armador   | 2,536 KiB, 29 recursos, TBT 13,521 ms y CLS 0.801; 15 movimientos registrados. El mayor movimiento individual es del footer (0.800) cuando se construye la interfaz. LCP observado corresponde a texto del footer, no a una pieza del configurador. | Reservar altura/estructura antes de montar Vue y revisar loader, incorporación de contenido y renderizado 3D. No interpretar el LCP como “ya se puede armar”: medir también cuándo la herramienta está lista y al elegir piezas. |
| Servicio  | LCP 1.62 s, CLS 0 y TBT 0 en esta corrida; todavía carga CSS/fuentes compartidas y logo grande para su presentación.                                                                                                                                | Mantenerlo ligero y corregir recursos comunes sin exigir una reescritura de la página.                                                                                                                                           |

Ejemplo concreto de imagen sobredimensionada: `https://techcomputer.com.mx/uploads/products/3cf93715-9226-4d06-baf5-31a6e2159182.webp`, **202,810 bytes y 1067×1600 px**, presentada en un espacio pequeño de departamento; Lighthouse estima que puede ahorrar unos 200 KB al ajustar resolución. El logo mide 805×316 px y pesa 21,910 bytes, presentado en el encabezado alrededor de 112×44 CSS px. No se infieren dimensiones de archivo únicamente de sus atributos HTML.

Las cinco páginas obtuvieron SEO 100/100 de Lighthouse; eso no invalida los hallazgos de canonical, contenido, negocio o elegibilidad comercial, que ese puntaje no cubre completamente. Tampoco significa que estén indexadas o posicionadas.

### Cloudflare y próximos pasos de medición

Las respuestas HTML muestran `server: cloudflare`, `cf-cache-status: DYNAMIC` y `cache-control: no-cache, private`. Hay Cloudflare enfrente, pero no hay evidencia de caché pública del HTML en las visitas revisadas. No se observaron desafíos 403/429 ni 5xx en la muestra HTTP. Los recursos servidos por Cloudflare y fuentes externas pueden cambiar entre sesiones/regiones; no se desactivó Cloudflare ni se midió directamente el origen.

Revisar tiempos del servidor/origen y política de caché por tipo de recurso. **No aplicar caché global de HTML** a páginas con sesión, tokens o información personalizada. Para estáticos versionados, verificar cabeceras y periodos de caché; Lighthouse detecta oportunidades. Repetir un laboratorio convencional en réplica representativa o con una ventana de prueba acordada, y contrastar con Search Console/CrUX cuando haya datos. Los objetivos de R38 son criterios para esa revisión, no un resultado ya demostrado.

## Calidad del catálogo y decisiones de indexación

Corte **local**, no conteo completo de campos de producción. R30 está trabajando el catálogo; repetir estos agregados al terminar su importación.

| Condición                                                                 | Productos activos no borrados | Publicados en categoría visible |
| ------------------------------------------------------------------------- | ----------------------------: | ------------------------------: |
| Total                                                                     |                         3,882 |                           3,681 |
| Sin registro de foto con ruta no vacía                                    |                 3,504 (90.3%) |                   3,338 (90.7%) |
| Sin descripción larga                                                     |                         3,882 |                           3,681 |
| Sin descripción larga ni corta                                            |                 3,113 (80.2%) |                   2,918 (79.3%) |
| Sin stock local ni de 24 horas                                            |                           201 |                               0 |
| Sin marca relacionada                                                     |                           499 |                             488 |
| Sin precio público positivo                                               |                             0 |                               0 |
| Con modelo separado                                                       |                           344 |                             311 |
| Nombres duplicados exactos, normalizando espacios exteriores y mayúsculas |    237 grupos / 503 productos |      228 grupos / 485 productos |

“No foto” significa ausencia de un registro útil en `product_images`, no se verificó la existencia física de cada archivo. “Tiene descripción” tampoco significa que sea buena: algunas solo dicen “Remate” o “Caja abierta”. En producción esas frases ya se repiten en la meta description de ocho y siete productos de la muestra, respectivamente. Ejemplos: [fuente Corsair RM750e en remate](https://techcomputer.com.mx/producto/fuente-corsair-rm750e-750w-80-plus-gold-pcie-51-modular-cp-9020295-na-rem840006691129) y [gabinete Xzeal caja abierta](https://techcomputer.com.mx/producto/gabinete-xzeal-xz110-1-rgb-con-ventana-matx-sfuente-rosa-xzcgb12p). La condición debe acompañar una descripción real del producto, no sustituirla.

Ejemplos locales de nombres repetidos: Volante Logitech G923, tres registros; Access Point TP-Link CPE220, dos; Bocina Logitech Megaboom 4 PLUS negra, dos. Pueden ser proveedores, condiciones o garantías distintas: comprobar SKU, modelo, condición y equivalencia antes de fusionar. Los grupos son de **nombre**, no una comprobación de duplicación exacta de `<title>` de todos los productos en vivo. Como el título se deriva del nombre más marca, existe riesgo de duplicación; no se debe afirmar una cantidad de títulos reales a partir de esta consulta.

### Regla recomendada por caso

| Caso                                                                                   | Tratamiento                                                                                                                                                                                                             |
| -------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Disponible, información suficiente y oferta diferenciada                               | Indexar y sitemap; ficha clara, modelo, atributos verificados, foto representativa y descripción útil.                                                                                                                  |
| Falta solo descripción de marketing, pero hay especificaciones claras, imagen y oferta | Puede indexarse; no exigir un número de palabras ni generar relleno. Explicar compatibilidad, uso y límites.                                                                                                            |
| Sin foto y sin contenido útil salvo nombre/precio                                      | Priorizar enriquecimiento. Si no aporta una oferta o explicación suficiente, `noindex,follow` temporal y fuera del sitemap; conservar acceso para cotizar. Revisar enlaces/tráfico antes de retirar páginas existentes. |
| Sin foto, pero ficha técnica y oferta útiles                                           | No aplicar `noindex` en automático. Puede conservar valor orgánico, aunque no esté lista para superficies de comerciante.                                                                                               |
| Agotado temporalmente                                                                  | Mantener 200 indexable si conserva valor y se espera reposición; OutOfStock, aviso visible, alternativas y sin fechas inventadas. No cambiar slug ni eliminar por unos días sin stock.                                  |
| Stock de proveedor confirmado                                                          | Mostrar claramente que no está en el local; marcar disponibilidad de acuerdo con posibilidad real de compra/surtido y plazo de preparación más tránsito.                                                                |
| Descontinuado, con equivalente real                                                    | Mantener ficha útil o 301 solo hacia sustituto suficientemente equivalente; no redirigir masivamente a categoría/inicio.                                                                                                |
| Retirado definitivamente sin equivalente ni utilidad                                   | 404/410, quitar de sitemap y enlaces. No es una penalización tener errores legítimos de este tipo.                                                                                                                      |
| Misma pieza repetida por proveedor                                                     | Preferir una ficha pública por identidad comercial, conservando variantes de precio/proveedor internamente cuando corresponda. Redirecciones y canonical solo después de comprobar equivalencia.                        |
| Nuevo, caja abierta, reacondicionado o garantía diferente                              | Diferenciar condición, precio, fotos y garantía. No fusionar automáticamente con el producto nuevo.                                                                                                                     |

No se detectaron publicados agotados en la base local. Eso no prueba una regla permanente de sincronización ni justifica despublicar todo agotado. El controlador actual devuelve 404 al despublicar; si la importación oculta automáticamente faltantes, puede provocar pérdida y recuperación repetida de URL. Revisar ese ciclo en la siguiente ronda antes de cambiarlo.

No hay columna GTIN dedicada ni claves GTIN/EAN/UPC en `specs` en este corte. Icecat intenta extraer candidatos desde SKU, incluso quitando prefijos de letras. Esto sirve para buscar coincidencias, **no valida identidad ni dígito verificador**. Aprovechar R30 para conservar identificador de fabricante confirmado, procedencia y fecha, sin escribirlo a partir de una conjetura.

## Estrategia de búsquedas y páginas destino

Son hipótesis comerciales, sin volúmenes ni posiciones inventados. Se elaboraron con catálogo, intenciones del negocio y contenido actual, sin SERP ni autocompletado automático. Validar prioridades con consultas y páginas reales de Search Console, cotizaciones recibidas y margen comercial que el dueño revise internamente.

### PC gamer y componentes: todo México

| Grupo / ejemplos de búsquedas                                             | Destino                                                                                                                     | Contenido que debe resolver                                                                                                                                                |
| ------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| “PC gamer México”, “computadora gamer armada”                             | Nueva `/pc-gamer`; enlazar `/tienda/pcs-armadas` y equipos existentes                                                       | Selección vigente, presupuesto, piezas, garantía, proceso de compra/cotización y alcance nacional. Evitar que dos páginas prometan exactamente lo mismo.                   |
| “PC gamer de 15000”, “PC gamer de 20000”, “PC gamer de 30000 pesos”       | Futuras `/pc-gamer/hasta-15000`, etc., únicamente con armados reales dentro del monto                                       | Total final, qué incluye/excluye, disponibilidad, opciones verificadas y fecha de revisión; incluir envío en el total cuando la promesa lo exija o desglosarlo claramente. |
| “PC para Fortnite”, “PC para Warzone”, “PC para Valorant”                 | Nueva colección por juego dentro de `/pc-gamer/para-…`                                                                      | Resolución, ajustes y pruebas propias con versión del juego, CPU/GPU/RAM y método. No publicar FPS estimados como medidos.                                                 |
| “PC gamer RTX 5060”, “PC con RTX 5070”                                    | Colección nueva solo para GPU realmente disponible                                                                          | Armados completos comparables, consumo, resolución y opciones; categorías GPU para quien compra solo la tarjeta.                                                           |
| “armar PC”, “armar PC gamer en línea”, “cotizar PC compatible”            | Existente `/arma-tu-pc`                                                                                                     | HTML introductorio, pasos, límites del verificador, ejemplos de equipos y enlace a asesoría.                                                                               |
| “PC gamer 1080p”, “PC gamer 1440p”                                        | Existentes `/equipos/gamer-1080p`, `/equipos/gamer-1440p`                                                                   | Usar ficha de equipo para configuración concreta; colección por resolución solo si después existe inventario suficiente y propósito distinto.                              |
| “PC para edición”, “PC para diseño”, “PC para escuela y oficina”          | Existentes `/equipos/estacion-creativa`, `/equipos/oficina-y-escuela` y `/asesoria`                                         | Aplicaciones/pruebas concretas, límites y actualizaciones posibles.                                                                                                        |
| “tarjetas de video”, “procesadores Ryzen”, “memoria RAM DDR5”, “SSD NVMe” | Categorías existentes: `/tienda/tarjetas-de-video`, `/tienda/procesadores`, `/tienda/memoria-ram`, `/tienda/almacenamiento` | Guía de selección breve, filtros útiles y fichas técnicamente diferenciadas.                                                                                               |
| “tarjetas madre ASUS”, “SSD Kingston”, “GPU MSI”                          | Páginas categoría × marca nuevas y seleccionadas                                                                            | Inventario suficiente, diferencias por modelo, compatibilidad y contexto. El filtro `?marca=` sigue siendo una utilidad, no una landing publicada automáticamente.         |

No crear una página para cada cantidad de dinero, sinónimo o combinación de GPU/juego/ciudad. Tampoco páginas de “PC gamer en cada estado” que solo cambien el nombre: la venta nacional se explica con cobertura de envío real.

### Servicio técnico: solo CDMX

| Grupo / ejemplos                                                                             | Destino                                                             | Condiciones                                                                                                                          |
| -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| “reparación de computadoras CDMX”, “servicio técnico PC Centro”                              | Existente `/servicio-tecnico`, página principal del taller          | Diagnóstico, problemas atendidos, proceso, domicilio, horario, garantía del servicio y forma de pedir cotización.                    |
| “mantenimiento PC gamer CDMX”, “limpieza PC”, “cambio pasta térmica Centro”                  | Sección existente; futura `/servicio-tecnico/mantenimiento-pc`      | Fotos antes/después con permiso, temperaturas medidas, alcance, precio orientativo solo si real, tiempo y exclusiones.               |
| “formateo de computadoras CDMX”, “instalación Windows Centro”                                | Nueva `/servicio-tecnico/formateo` si realmente se ofrece           | Respaldo, privacidad, licencias, drivers, autorización y qué se entrega. No vender una licencia inexistente.                         |
| “reparación laptops CDMX”, “mantenimiento laptop Centro”                                     | Nueva `/servicio-tecnico/laptops` si el taller confirma alcance     | Marcas/modelos y fallas atendidas; no prometer reparación de tarjeta lógica si no la hacen.                                          |
| “armado de PC CDMX”, “armar PC Plaza de la Tecnología”                                       | Nueva `/servicio-tecnico/armado-pc`; enlazar configurador           | Diferenciar mano de obra local de compra de una PC nacional; pruebas de estabilidad, cableado y condiciones para piezas del cliente. |
| “servicio técnico cerca de Plaza de la Tecnología”, “reparación computadoras Uruguay Centro” | `/servicio-tecnico` + `/contacto` y Perfil de Negocio               | Pin de la tienda, entrada 1, planta baja y locales; fotos de cómo llegar. No abrir páginas repetidas por cada calle o colonia.       |
| “actualizar PC”, “poner SSD o más RAM CDMX”                                                  | Sección existente y `/asesoria`; separar solo con casos suficientes | Compatibilidad y costo de pieza/mano de obra distinguidos.                                                                           |

### Programmatic SEO que sí puede sostener el catálogo

Ya existen precio, stock, categoría, marca, piezas de Build, uso y parte de las especificaciones. Eso permite pilotos limitados; no justifica generar toda combinación posible.

1. **Equipos por presupuesto:** seleccionar configuraciones completas cuya suma sea actual y que pasen el validador. Dar alternativas y explicar sacrificios reales. Si falta stock o el precio rebasa el rango, recalcular la selección; no mantener una promesa falsa para conservar la URL.
2. **Equipos por uso/resolución:** partir de Build y asesoría; requieren revisión técnica y pruebas, especialmente para juegos. Los datos de compatibilidad estimada no son benchmarks.
3. **Categoría × marca:** comenzar con pares de inventario amplio y demanda observada en Search Console. Usar páginas estables aprobadas, no hacer indexable toda combinación de filtros.

Reglas editoriales propuestas, no requisitos de Google: aprobar una colección cuando ofrezca al menos tres opciones útiles y disponibles (para categoría × marca, preferentemente cinco), diferencias explicables, selección propia, enlaces rastreables y respuesta a una necesidad distinta. Una ficha de equipo concreta puede ser útil con un solo armado; no se le aplica el mínimo de colección. No fijar mínimo de palabras: sí exigir información que no sea reemplazar un nombre en una plantilla.

El piloto debe tener responsable y fecha de revisión, canonical propio, contenido visible antes de JavaScript, precio/stock sincronizados y eliminación del sitemap si pierde calidad de manera sostenida. Pérdidas breves de stock pueden mantener página útil con alternativas. Si dos páginas seleccionan prácticamente lo mismo y responden lo mismo, fusionar intenciones. Revisar resultados a 28 y 56 días sin prometer plazo de indexación o ventas. Referencia: [políticas de spam de Google](https://developers.google.com/search/docs/essentials/spam-policies), en particular abuso de contenido a escala y páginas puerta.

## Google Merchant Center: viable con condiciones

**Viabilidad técnica del feed: alta; preparación comercial actual: insuficiente para afirmar elegibilidad.** Las fichas y rutas revisadas ofrecen “A mi cotización”, folio/PDF y WhatsApp. No se identificó en este alcance un checkout público para completar compra. Antes de invertir en un feed, resolver si el flujo puede cumplir los [requisitos del sitio y de transacción de Merchant Center](https://support.google.com/merchants/answer/6150244). Un formulario de cotización o una transferencia anunciada no demuestran por sí mismos una compra completa. La aprobación final corresponde a Google.

| Campo del feed                    | Fuente posible                               | Estado / trabajo necesario                                                                        |
| --------------------------------- | -------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `id`                              | ID/SKU público estable                       | Disponible; evitar duplicar la misma oferta por proveedor. Mantener el ID entre sincronizaciones. |
| `title`, `description`            | Nombre y descripción                         | Completar y limpiar; “Remate” no describe el artículo.                                            |
| `link`                            | Ruta de producto HTTPS                       | Existe; usar host/canonical oficial y destino indexable accesible.                                |
| `image_link`, adicionales         | `product_images`                             | Cobertura baja. Usar fotos reales accesibles y conformes a políticas; no placeholders.            |
| `price`                           | `publicPrice()`                              | Disponible en MXN con IVA; igualar ficha, feed y compra final.                                    |
| `availability`                    | Stock local/proveedor                        | Disponible con reglas por confirmar; evitar vender como existente lo que no se puede surtir.      |
| `brand`, `gtin`, `mpn`            | Brand y fabricante/Icecat                    | Marca incompleta y sin GTIN dedicado/verificado. Modelo no equivale automáticamente a MPN.        |
| `condition`                       | Estado comercial                             | Formalizar nuevo/usado/reacondicionado. “Remate” solo describe una promoción, no la condición.    |
| `shipping` / servicio de cuenta   | Política nacional y logística                | No existe evidencia de una tabla aprobada de costos/plazos/cobertura. Definirla antes del feed.   |
| Devoluciones                      | Política publicada y configuración de cuenta | Falta página pública clara y condiciones consistentes. Separar garantía de devolución.            |
| Categoría Google / `product_type` | Mapeo de categorías internas                 | Preparar una tabla de correspondencias, no enviar nombres internos como códigos Google.           |

En el corte local, solo 34 publicados reúnen foto, marca y alguna descripción; esto aún no acredita calidad ni elegibilidad. Hay 2,460 SKU numéricos con longitud y dígito de control compatibles con GTIN (3,138 al retirar prefijos); son candidatos, **no GTIN confirmados**. Verificación guardada en `catalog-readiness.json`.

No usar `identifier_exists=no` para ocultar un GTIN desconocido cuando el fabricante sí lo asignó. Reservarlo para productos que realmente carecen de identificadores comerciales; revisar armados propios por separado. Datos y formato: [especificación de productos de Merchant Center](https://support.google.com/merchants/answer/7052112).

Propuesta de piloto: 20–50 productos con foto, identidad verificada, descripción, precio/stock confiables, envío y proceso de compra resueltos. Generar XML/TSV público mediante Laravel y actualización compatible con hosting compartido; no requiere Node en producción, colas ni un servicio de pago. Asegurar renovación cuando cambien precio o stock; una descarga programada por Google con datos viejos no basta. Ampliar cuando los diagnósticos estén resueltos. No se implementó ni subió feed en R32.

## Búsqueda con IA: contenido que puedan citar

La recomendación es hacer cada página clara, verificable y útil: respuesta breve al inicio, especificaciones en tablas HTML, precio y fecha cuando sean relevantes, cobertura comercial explícita, responsable técnico y pruebas con método. JSON-LD ayuda a describir entidades; no hace que una afirmación sea verdadera ni garantiza una cita.

Para AI Overviews/AI Mode siguen siendo relevantes la indexación y las buenas prácticas normales. Google no exige un archivo ni esquema especial para estas funciones. Referencia: [funciones de IA y sitios web](https://developers.google.com/search/docs/appearance/ai-features).

Para ChatGPT, distinguir controles de rastreo: `OAI-SearchBot` sirve a descubrimiento de búsqueda; `GPTBot` corresponde a entrenamiento y `ChatGPT-User` a solicitudes de usuarios. Una decisión sobre entrenamiento no debe convertirse accidentalmente en un bloqueo de búsqueda. Verificar reglas de Cloudflare y respuestas por agente/IP oficial con logs; el éxito de este rastreo genérico no demuestra acceso de esos bots. Referencia: [documentación de rastreadores de OpenAI](https://developers.openai.com/api/docs/bots). No se auditó una configuración privada de Cloudflare.

### ¿Vale la pena llms.txt?

`/llms.txt` devolvió 404. **Prioridad baja, opcional.** Es una propuesta experimental; no hay evidencia aquí de que crearlo genere citas, posiciones o ventas. No sustituye sitemap, robots ni contenido HTML. No dedicar una ronda antes que indexación, catálogo y páginas comerciales. Podría hacerse un archivo breve más adelante si aparece un consumidor documentado útil o el dueño lo pide; medir usos reales, sin presentarlo como requisito de Google/ChatGPT.

### Experiencia propia que Tech Computer sí puede demostrar

- Publicar casos del taller: síntomas, diagnóstico, solución, tiempo y pruebas, con permiso y sin datos del cliente. Fotos propias del local y del trabajo.
- Para PC gamer: configuración exacta, versiones, resolución, calidad gráfica, temperaturas y consumo medidos; explicar el procedimiento. Diferenciar resultados medidos de estimaciones.
- Firmar guías con el técnico responsable y una presentación real de su experiencia; revisión cuando cambien piezas o recomendaciones.
- Explicar compatibilidad con ejemplos y límites del armador: una ficha Icecat incompleta no debe producir una garantía de compatibilidad falsa.
- Mostrar fotos reales de armados, empaque y entregas nacionales sin exponer domicilios. Describir qué incluye la garantía y cómo recibir atención.
- Responder preguntas de clientes con ejemplos del negocio, sin copiar catálogos ni generar miles de textos intercambiables. Icecat ayuda a precisión técnica; no reemplaza experiencia propia.

No convertir E-E-A-T en un porcentaje inventado. El objetivo es que un cliente o un sistema pueda comprobar quién habla, qué probó y qué vende.

## Acciones del dueño fuera del sitio

### Perfil de Negocio de Google

- [ ] Revisar categoría principal según la actividad real: buscar en el selector la categoría disponible más cercana a tienda de informática. Considerar como secundarias las de reparación/servicio de computadoras si efectivamente corresponden. No se verificó aquí el catálogo de categorías ni la configuración actual del Perfil.
- [ ] Cargar servicios reales: diagnóstico, mantenimiento/limpieza, pasta térmica, actualización RAM/SSD, armado y reparación; laptops/formateo solo tras confirmar alcance. Precios y tiempos, cuando puedan sostenerse.
- [ ] Confirmar domicilio, pin exacto, entrada y locales, horario habitual y festivos, teléfono, sitio oficial y zona de servicio local. Los envíos nacionales de productos no convierten al taller en servicio presencial nacional.
- [ ] Subir fotos propias actuales: fachada de la plaza, acceso correcto, local, mostrador, técnicos y equipos; mantener una cadencia razonable de novedades y publicaciones útiles, sin prometer que publicar semanalmente mejore posiciones.
- [ ] Pedir reseñas de experiencias reales a todos los clientes, sin premio, descuento ni selección de clientes satisfechos. Responder también críticas. Se puede imprimir un **QR adicional de reseñas** que lleve al enlace oficial del Perfil; conservar aparte el QR del ticket que sirve para su función actual. [Google permite pedir reseñas mediante enlace o QR y prohíbe incentivos](https://support.google.com/business/answer/3474122).

### Search Console

- [ ] Confirmar propiedad de dominio o cobertura de ambas variantes; enviar `https://techcomputer.com.mx/sitemap.xml` y revisar que se lea sin errores.
- [ ] Exportar páginas indexadas/no indexadas, canonical elegida, soft 404, 404 y “rastreada/descubierta sin indexar”. Tomar una línea base antes de cambiar políticas.
- [ ] Inspeccionar muestras de categoría página 2, producto completo, producto incompleto, equipo, servicio y host www. Comparar HTML renderizado y canonical elegida.
- [ ] Revisar informes de productos, merchant listings y Core Web Vitals móviles; corregir causas y pedir validación después. Un resultado del laboratorio no reemplaza los datos de campo.
- [ ] Exportar consultas y páginas de los últimos tres meses, separando búsquedas de marca, PC gamer y servicio local. Medir clics y cotizaciones/contactos útiles, no solo impresiones.

### Merchant Center, Bing y consistencia del negocio

- [ ] Merchant Center: verificar/reclamar dominio, revisar requisitos de compra y políticas, configurar México/MXN, envío y devoluciones; después cargar el piloto y resolver diagnósticos. Fichas gratuitas no requieren comprar anuncios, pero tampoco aseguran exposición.
- [ ] Bing Webmaster Tools: verificar/importar propiedad, enviar sitemap, revisar inspección de URL y diagnósticos. IndexNow puede evaluarse después para avisos de cambios; no es condición para comenzar.
- [ ] Unificar nombre público **Tech Computer**, razón social cuando proceda, domicilio completo, WhatsApp/teléfono y horarios en sitio, Perfil, Bing, redes, tickets y directorios existentes. No añadir palabras clave al nombre del Perfil que no formen parte del negocio.
- [ ] Entregar al responsable web los datos faltantes: CP, coordenadas del pin, horario y festivos, URL oficial del Perfil/redes, política nacional de envío, devolución y garantías, condiciones de caja abierta y alcance real del taller.

## Diez pendientes de mayor impacto

El orden combina impacto comercial y técnico. Esfuerzo relativo: bajo = ajuste acotado; medio = varias plantillas/datos; alto = proceso comercial o contenido sostenido. No son estimaciones de costo ni autorizaciones para implementar.

|   # | Pendiente                                                                                                | Impacto                                   | Esfuerzo        | Ronda                   |
| --: | -------------------------------------------------------------------------------------------------------- | ----------------------------------------- | --------------- | ----------------------- |
|   1 | Corregir canonical de paginación y páginas numéricas inexistentes; controlar filtros                     | Alto: descubrimiento de miles de fichas   | Medio           | R33                     |
|   2 | Enriquecer y depurar fichas prioritarias: foto real, descripción útil, identidad, condición y duplicados | Alto: utilidad y conversiones             | Alto, continuo  | R34, coordinada con R30 |
|   3 | Definir y publicar envío nacional, devolución, garantía y proceso real de compra/cotización              | Alto: confianza y viabilidad comercial    | Medio/alto      | R35                     |
|   4 | Reforzar servicio CDMX y contacto: horario, ubicación exacta, alcance y casos propios                    | Alto: captación local                     | Medio           | R36                     |
|   5 | Redirigir www a sin www y hacer que robots servido anuncie sitemap y coincida con despliegue             | Alto técnico; ejecución acotada           | Bajo            | R33                     |
|   6 | Completar entidad del negocio, WebSite, BreadcrumbList y Product/Offer coherentes                        | Medio/alto: comprensión y elegibilidad    | Medio           | R37                     |
|   7 | Optimizar carga móvil, imágenes y ejecución del inicio/armador según trazas                              | Alto en las páginas afectadas             | Medio/alto      | R38                     |
|   8 | Crear la página principal PC gamer nacional y mejorar HTML informativo del armador                       | Alto para el nicho prioritario            | Medio           | R39                     |
|   9 | Preparar piloto Merchant Center después de resolver compra, identidad y políticas                        | Alto potencial, condicionado a aprobación | Medio           | R40                     |
|  10 | Medir Search Console y Perfil; mejorar enlaces a productos/equipos y probar pocas colecciones útiles     | Alto como ciclo de adquisición            | Medio, continuo | R36/R39/R41             |

### Rondas propuestas y criterio de terminado

**R33 · Rastreo y canonical coherentes.** Objetivo: una URL oficial por contenido y descubrimiento correcto de la serie de categorías. Terminado cuando http/www/barra final llevan al destino previsto conservando ruta; página 2 tiene canonical propio y contenido diferente; página imposible devuelve 404; filtros siguen política explícita; buscador y rutas operativas no se indexan; robots real anuncia sitemap; sitemap solo contiene destinos 200 indexables conforme a reglas unificadas. Añadir pruebas de feature de estas reglas y verificar muestras en producción y Search Console después de desplegar.

**R34 · Catálogo listo para búsqueda.** Objetivo: aprovechar R30 sin publicar fichas intercambiables. Terminado cuando exista reporte repetible de completitud y duplicados, un lote prioritario aprobado por el dueño (por ejemplo, 100 componentes/equipos de mayor interés gamer) con foto útil, atributos comprobados y descripción propia suficiente, identidad y condición diferenciadas; existan reglas para agotados/retirados y para retirar/restaurar `noindex` sin perder URL. Registrar GTIN verificado con procedencia cuando exista. No exigir que los 3,882 productos tengan texto largo para terminar el primer lote.

**R35 · Venta nacional confiable.** Objetivo: hacer comprensible y viable comprar desde México. Terminado cuando el dueño apruebe y se publiquen cobertura, costo/plazos de envío, preparación, condiciones de pago, devolución, garantía y contacto; el total visible coincida con lo que se cobra; se determine y documente si el flujo satisface Merchant Center o si seguirá siendo solo cotización. No implementar pagos o prometer elegibilidad sin resolver esa decisión comercial.

**R36 · Servicio técnico CDMX y presencia local.** Objetivo: que un cliente cercano identifique qué atienden y cómo llegar. Terminado cuando servicio/contacto tengan textos concretos, NAP unificado, horario/pin/CP comprobados, alcance del taller confirmado y primeros casos/fotos propios; el dueño haya revisado Perfil y servicios, y cuente con enlace/QR de reseñas independiente. Medir contactos locales con una línea base, sin prometer posiciones.

**R37 · Datos estructurados verificables.** Objetivo: implementar el grafo propuesto con datos visibles. Terminado cuando los ocho tipos de página tengan los nodos aplicables, ids estables y breadcrumb coincidente; Product/Offer refleje precio MXN, condición, stock e imagen reales; envío/devolución use la política aprobada; no se inventen GTIN, geo, horario ni reseñas. Validar HTML final con Rich Results Test y Schema Markup Validator, guardar resultados y corregir errores aplicables. Las advertencias se documentan; no exigir que Google muestre resultados enriquecidos para cerrar desarrollo.

**R38 · Rendimiento móvil y medición comparable.** Objetivo: reducir trabajo y transferencia que impiden usar el sitio. Terminado cuando se hayan corregido las causas verificadas, especialmente carga de imágenes, animación/3D y dependencias comunes, y exista repetición controlada de las cinco páginas con tres corridas por página y condiciones documentadas. Conservar una página/browser a la vez. Si se requiere relajar la cortesía para un laboratorio convencional, acordarlo antes o usar una réplica representativa. Objetivos orientativos de campo: LCP ≤ 2.5 s, CLS ≤ 0.1 e INP ≤ 200 ms en p75; laboratorio TBT ≤ 200 ms. No declarar cumplimiento de campo a partir de estas pruebas restringidas.

**R39 · PC gamer nacional y primer piloto editorial.** Objetivo: captar compra de equipos y armado por necesidades distintas. Terminado cuando exista una página principal gamer clara, armador con explicación HTML y enlaces a equipos, y un piloto acotado de presupuestos/usos o categoría × marca que pase las reglas de calidad. No crear landings que compitan por la misma intención; publicar benchmarks solo si se midieron.

**R40 · Piloto Merchant Center.** Depende de R34/R35 y las reglas comerciales de R37. Objetivo: fichas gratuitas con datos consistentes. Terminado cuando dominio/configuración estén verificados por el dueño, el feed piloto de 20–50 ofertas elegibles se actualice con precio/stock y se hayan atendido diagnósticos de datos y políticas. Si el modelo sigue solo como cotización y no cumple requisitos, cerrar con decisión documentada de posponer el programa; no generar miles de rechazos para probar.

**R41 · Medición, enlaces y contenido de experiencia.** Objetivo: ampliar únicamente lo que sirve. Terminado cuando exista línea base de Search Console/Bing, revisión de páginas sin enlaces con alcance suficiente, eventos de contacto/cotización sin datos personales y revisión a 28/56 días de los pilotos. Producir casos y pruebas propios en una cadencia que el taller pueda sostener. `llms.txt` queda opcional y al final de esta lista.

## Cambios y verificaciones de R32

- Creado: `docs/seo-auditoria.md`.
- Sin cambios/borrados de código, configuración, dependencias del proyecto o datos; sin commits. Los cambios previos de otras rondas se conservaron.
- Herramientas auxiliares y dependencias de auditoría aisladas en `/tmp/r32/`, sin incorporarlas a `package.json` ni al lockfile del proyecto.
- Verificado: respuestas HTTP y HTML de la muestra, sitemap completo, reglas en código, JSON-LD real, agregados SQLite de solo lectura y laboratorio móvil conforme a los límites descritos.
- No se ejecutaron build, types:check, Pint ni suite de pruebas del proyecto: esta ronda prohíbe generar o reformatear código y solo añade documentación. No se usó `migrate`, seeders, Tinker ni escrituras a la base. La validación de software corresponde a las rondas de implementación.
- Pendiente externo: validación con las cuentas del dueño, Rich Results Test remoto, datos de campo, comprobación comercial de políticas y validación de indexación por buscadores.

## R33 implementada

Implementada el 10 de noviembre de 2026, sin migraciones, escrituras en la base de desarrollo, secretos ni commits.

- Host: middleware global, únicamente en producción y cuando el host de `APP_URL` no comienza con `www.`. La variante `www.<host de APP_URL>` recibe 301 directamente a HTTPS, conservando ruta y consulta. Canonical, `og:url`, URLs e imágenes locales del JSON-LD y sitemap se construyen con `APP_URL`, incluso al recibir otro host.
- Robots: comprobado en el repositorio que el archivo físico contenía exactamente la respuesta observada en R32, que `.htaccess` no envía archivos existentes a Laravel y que el `rsync` de actualización conserva archivos antiguos. Se eliminó `public/robots.txt`, se excluye y verifica su ausencia en el ZIP, y `DEPLOY.md` indica borrar la copia del servidor. La ruta dinámica anuncia el sitemap absoluto y solo bloquea `/admin`, `/cotizacion/` y `/carrito`; permite CSS, JS, imágenes, filtros y búsquedas. No se inspeccionó el sistema de archivos privado del hosting.
- Paginación: página 1 canonicaliza a la base; páginas válidas siguientes conservan `?page=N` y añaden «Página N» al título. Las páginas inválidas o superiores a la última devuelven 404, también en búsqueda. Orden, vista, modo y campañas se omiten del canonical. Los filtros conservan su identidad (y página) sin parámetros de presentación, con `noindex,follow`. Categorías vacías llevan `noindex,follow`, mantienen el mensaje útil existente y se excluyen del sitemap. `/buscar` mantiene `noindex`.
- Publicación: listados y sitemap comparten el scope de producto publicado con categoría visible; las fichas de productos de categorías ocultas devuelven 404. El sitemap incluye únicamente categorías con productos públicos propios o de hijos visibles, productos públicos, equipos publicados y las seis páginas principales; no incluye parámetros.

### Fuente de lastmod

No se usa la hora de la visita. Las seis páginas principales toman la última modificación del layout y su plantilla (o `BuildLab.vue` en el armador); inicio, tienda y armador consideran además las fechas del catálogo, categorías y equipos publicados. El ZIP conserva las fechas de archivos: no se debe ejecutar `touch` masivamente al desplegar. Los cambios en parciales o contenido editorial externo a estas fuentes requieren actualizar también la plantilla que los integra.

En producto, `lastmod` procede de `products.updated_at`: guardar precio, existencias, textos, especificaciones o publicación mediante Eloquent lo renueva; las altas, modificaciones y bajas de fotos ahora tocan también el producto. Esto incluye guardados de enriquecimiento Icecat por modelos. En equipo se toma el máximo entre su `updated_at` y el de sus piezas (incluidas las eliminadas lógicamente), para reflejar precios, stock, textos y fotos de las piezas; `syncParts()` toca el equipo cuando cambia la composición o cantidades. Nombre, imagen y textos del equipo renuevan su propia fecha al guardarse. Las escrituras SQL directas que no actualicen timestamps no pueden detectarse automáticamente. Estos timestamps pueden incluir guardados administrativos; no son una fecha editorial auditada de cada campo. No se reescribieron fechas históricas.

### Verificación local y archivos

Desde la raíz `techcomputer`, se ejecutaron por separado `bash .delegate/verify.sh types`, `check`, `test` y `build` (no ejecutar `all`, pues incluye migración y siembra). Resultado: types y build correctos; check sin errores ni advertencias, 155 archivos con formato correcto y 117 revisados por lint; Pint completo ejecutado por `test` y comprobado aparte (`--dirty` no está disponible porque el envoltorio Docker no expone Git); 249 pruebas PHP con 2,890 aserciones y 92 pruebas JS en siete archivos. Las nueve pruebas nuevas de SEO reúnen 75 aserciones. PHPUnit utiliza SQLite en memoria. El build conserva la advertencia de tamaño de chunks mayores de 500 kB.

Creados: `app/Http/Middleware/CanonicalHost.php`, `app/Support/Seo.php`, `tests/Feature/SeoTest.php`. Cambiados: `bootstrap/app.php`, controladores `ShopController` y `SitemapController`, modelos `Product`, `ProductImage` y `Build`, layout público, vistas de categoría/búsqueda/producto/equipo, `DEPLOY.md`, este documento y `../herramientas/empaquetar.sh`. Borrado: `public/robots.txt`. El verificador aplica formato al documento. Se conservaron los cambios previos de otras rondas.

Paquete de aplicación: `herramientas/paquetes/app-20261110.zip`, generado con `bash herramientas/empaquetar.sh --solo-app`. No incluye robots físico, datos ni secretos.

### Verificación en producción para el dueño

Después de desplegar, configurar `APP_URL=https://techcomputer.com.mx`, renovar cachés y borrar el robots antiguo según `DEPLOY.md`:

```bash
curl -sS -D - -o /dev/null 'https://www.techcomputer.com.mx/tienda/componentes?page=2&utm_source=r33'
curl -sS -D - -o /dev/null 'http://www.techcomputer.com.mx/tienda/componentes?page=2&utm_source=r33'
curl -sS 'https://techcomputer.com.mx/robots.txt'
curl -sS 'https://techcomputer.com.mx/tienda/componentes?page=2' | grep -E '<title>|canonical|og:url'
curl -sS -o /dev/null -w '%{http_code}\n' 'https://techcomputer.com.mx/tienda/componentes?page=99999'
curl -sS 'https://techcomputer.com.mx/tienda/componentes?min=99999999' | grep -E 'robots|canonical|Sin coincidencias'
curl -sS 'https://techcomputer.com.mx/sitemap.xml'
```

Esperado: www devuelve 301 con `Location: https://techcomputer.com.mx/tienda/componentes?page=2&utm_source=r33`; robots anuncia `Sitemap: https://techcomputer.com.mx/sitemap.xml`; página 2 responde 200 con «Página 2», canonical y `og:url` propios; página imposible devuelve 404; filtro vacío muestra mensaje y `noindex,follow`. Si cPanel o una regla previa fuerza primero HTTPS conservando www, habrá un salto antes de Laravel: ajustar esa regla del hosting para que la petición llegue al middleware o vaya directamente al destino final. Laravel no puede interceptar respuestas emitidas antes de PHP ni archivos estáticos servidos directamente por Apache. Comprobar también www en una ficha y el inicio.

En Search Console: reenviar sitemap; inspeccionar en vivo la categoría base y página 2 (200, canonical declarado propio y HTML con productos diferentes), una ficha, una URL www redirigida, un filtro y una categoría vacía (`noindex` rastreable). Comparar posteriormente canonical elegida por Google con la declarada y revisar exclusiones, soft 404 y lectura del sitemap. La indexación y la canonical elegida pueden tardar en reflejar el despliegue. Estas verificaciones del hosting y de Search Console quedan pendientes del dueño; no se ha desplegado desde esta ronda.

## R38 implementada

Implementación y medición: 10 de noviembre de 2026. No se hicieron migraciones, commits ni escrituras en la base de desarrollo. La identidad HUD y el emblema de partículas se conservan. El póster se capturó del canvas original, en ATS y completamente ensamblado; no es una ilustración distinta. Las dos resoluciones mantienen sus proporciones al cambiar el viewport.

### Cambios entregados

- Inicio: Three.js pasa a importación dinámica después de `load`, dos cuadros de pintado y un turno ocioso. La cadena de posprocesado, incluido OutputPass, llega después. El póster se dibuja una sola vez en un canvas 2D ligero y ocupa la misma posición hasta el primer render correcto y permanece como respaldo si WebGL falla. El estado inicial del render ya está ensamblado para evitar que el póster se transforme en partículas dispersas al sustituirlo. El movimiento, dispersión por scroll y paletas siguen disponibles.
- Celular/lowPower: DPR máximo 1.25, 2,800 partículas en celular / 4,200 en otros equipos de bajo consumo, frente a unas 11,000 en escritorio; máximo 30 cuadros por segundo. Se comparó omitir el posprocesado: oscurecía demasiado el emblema. Se conserva bloom con sus blancos y brillo, calculando solo su halo a media resolución; las partículas conservan su resolución. El render se pausa al salir el hero de pantalla y con `visibilitychange`; se reanuda al volver.
- JavaScript común: la galería se importa solo donde existe. El inicio deja de precargar Three.js/OutputPass en su árbol estático. El armador separa su entrada de Vue/BuildLab/3D y los importa después de pintar el loader, con altura ya reservada. El armado de la interfaz no desplaza el pie visible.
- `ImageVariants`: originales intactos, convenciones `foto.jpg.400w.webp` / `foto.jpg.800w.webp`, proporciones y transparencia conservadas. No amplía fotos pequeñas y los descriptores `w` corresponden a dimensiones reales. Si solo existe una variante se anuncia esa y el original; si no hay ninguna, se sirve únicamente el original. Incluye límites de memoria/píxeles para GD. `WebpImage` genera las variantes de las fotos nuevas, incluidas las de Icecat; no se modifica el esquema.
- Tarjetas, carruseles, departamentos, fichas, miniaturas y lightbox reciben fuentes responsivas. La principal de la ficha lleva `fetchpriority="high"` y no tiene `loading="lazy"`; las otras sí. El autoplay espera a `window.load`. El logo predeterminado tiene archivos de 224/308 px como máximo; los logos personalizados reciben versiones que caben en 224×88 / 308×120, hasta 2× su presentación.
- `imagenes:variantes --limit=25`: procesa originales pendientes cada 15 minutos desde el scheduler ya existente, sin traslapes. La ejecución es repetible y no actualiza productos, imágenes ni sus fechas. El comando prepara también el logo personalizado existente. Sin GD WebP o sin archivos válidos se conserva el original. No se agrega otra entrada de Cron ni una variable de entorno.
- Categoría: los filtros llegan cerrados en celular desde el HTML; en escritorio se muestran con CSS. Se elimina el cierre posterior al pintado que hacía saltar el listado. Las fotos tienen geometría reservada y las imágenes directas de tarjeta quedan contenidas dentro de ella. El armador reserva su altura desde estilos en línea; su loader prioriza el emblema y usa `transform` para el barrido, con espacio fijo para porcentaje y mensaje.
- Apache: caché de un año `immutable` para archivos estáticos de `build/`, 30 días para `uploads/`; compresión condicional. `FilesMatch` evita asignar esas cabeceras al front controller cuando se pide un archivo inexistente. El HTML conserva su política de Laravel.
- Errores: 404 con el layout público, buscador, cuatro destinos comerciales y título “Página no encontrada | Tech Computer”, `noindex,follow` y estado HTTP 404. 500 y 503 mantienen identidad, idioma y código HTTP, con `noindex,nofollow`; sus vistas no consultan la base, sesión, configuración comercial ni manifest de Vite y no muestran excepciones internas.

### PageSpeed Insights de producción: intento “antes”

Se consultaron secuencialmente las cinco URL exactas de la tabla de R32, mediante `https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=…&strategy=mobile`, sin clave. Las cinco respuestas fueron **HTTP 429, cuota diaria de la API agotada**. Se guardaron completas en `/tmp/r38/antes/{inicio,categoria,producto,armador,servicio}.json`. No hubo `lighthouseResult`, `loadingExperience` ni `originLoadingExperience` utilizables: **laboratorio PSI y CrUX de URL/origen no disponibles**, no cero ni aprobados. No se intentó evadir la cuota ni se repitieron en paralelo.

El bloque reproducible para las cinco páginas está en [DEPLOY.md](../DEPLOY.md#r38-imágenes-velocidad-móvil-y-errores). Ejecutarlo tras desplegar y revisar sus estados HTTP; si vuelve a responder 429, conservar la respuesta y repetir en otra ventana de cuota. No comparar directamente estas cifras locales con PSI/CrUX.

### Laboratorio local: tres corridas por página

Se conservó una copia previa al cambio en `/tmp/r38/baseline-app/` (coincidente con el índice de Git al iniciar R38), con compilación propia. Dos bases SQLite temporales contienen el catálogo público y excluyen usuarios, clientes, ventas, cotizaciones y sesiones. Para la ficha Linksys, que no tenía fotos en el catálogo local, se replicaron en **ambas** bases las mismas siete imágenes públicas de la ficha de producción. Se excluyeron las tablas operativas y se anonimizaron los costos en ambas bases temporales; no se imprimieron secretos. No se levantó Vite de desarrollo: Laravel corrió con `APP_ENV=production`, `APP_DEBUG=false`, caché/sesión en memoria y build compilado, en puertos 8039 (antes) y 8038 (después).

Lighthouse 13.6.0, Chromium 157 de Playwright, perfil móvil predeterminado, CPU ×4 y throttling simulado de red. Tres navegaciones por URL, una a la vez, navegador nuevo y cerrado entre cada corrida. Se revisó `free -m` y el runner comprueba memoria disponible antes de lanzar el navegador (se detiene por debajo de 2 GB). Los recursos no tuvieron la cola artificial de R32. Los JSON, scripts y la mediana por métrica están en `/tmp/r38/{antes-local,despues}/` y `/tmp/r38/metrics.json`.

<!-- R38_METRICS_START -->

| Página    | Antes: rendimiento / LCP / CLS / TBT | Después: rendimiento / LCP / CLS / TBT |
| --------- | -----------------------------------: | -------------------------------------: |
| inicio    |        60 / 1.71 s / 0.000 / 5971 ms |          63 / 1.72 s / 0.000 / 3483 ms |
| categoria |           82 / 1.71 s / 0.331 / 0 ms |             99 / 1.71 s / 0.016 / 0 ms |
| producto  |           96 / 2.63 s / 0.000 / 0 ms |             98 / 2.25 s / 0.000 / 0 ms |
| armador   |        45 / 3.96 s / 0.008 / 2065 ms |          39 / 5.18 s / 0.001 / 2033 ms |
| servicio  |           99 / 1.56 s / 0.033 / 0 ms |             99 / 1.56 s / 0.032 / 0 ms |

<!-- R38_METRICS_END -->

Los valores de esta tabla son **medianas locales por métrica**, no resultados de campo. R32 tuvo una sola corrida con cola artificial: sus números siguen arriba como referencia histórica, no se les llama mediana. Este servidor PHP local no aplica `.htaccess` ni compresión Apache; son mediciones de carga fría y no demuestran los tiempos de Cloudflare ni del hosting. WebGL por software y la variación del equipo afectan TBT; el inicio todavía requiere contraste en un teléfono real.

**Armador:** reservar el espacio quita al footer como candidato LCP inicial. En la réplica anterior Lighthouse elegía texto del pie; ahora elige el emblema del loader. Su LCP simulado es mayor y no se presenta como una mejora. La traza observada pinta el loader alrededor de 0.4 s; el LCP simulado no significa que el configurador ya sea utilizable. Las optimizaciones de carga y CLS no eliminan todo el costo de su escena. Queda contrastar LCP, tiempo hasta herramienta lista e interacción con piezas después del despliegue; no se oculta esta limitación con el puntaje SEO.

### Verificaciones y evidencia

- `bash .delegate/verify.sh types`, `check`, `test` y `build`, desde la raíz del repositorio (o `bash ../.delegate/verify.sh …` desde `sistema`). Tipos y lint/formato sin errores; Pint completo incluido y verificado aparte; `--dirty` no funciona en el contenedor porque la raíz Git está fuera de `/app`. PHP: **257 pruebas**, JavaScript: **92 pruebas**. Ocho pruebas nuevas de feature cubren variantes, transparencia, tamaños reales, respaldo parcial/total, creación desde subida y descarga, límite e idempotencia, logo, prioridades de galería, errores con código/idioma/noindex y reglas de estáticos. Las pruebas PHP usan SQLite en memoria.
- Navegador: el canvas monta Three.js en ambas anchuras; se verifican preset ligero, pausa fuera de pantalla y respuesta al evento de pestaña oculta. Se bloquea una imagen durante más de 5 s para demostrar que la galería no gira antes de `load`, luego gira y abre el lightbox con `srcset`/`sizes`. Registro: `/tmp/r38/{capture,gallery}.log`.
- Apache 2.4 temporal en Docker: `/build/assets/app-12345678.css` → `public, max-age=31536000, immutable`; `/uploads/photo.webp` → `public, max-age=2592000`; `/` y archivos estáticos inexistentes reenviados al front controller → sin esas cabeceras. CSS con `Accept-Encoding: gzip` → `Content-Encoding: gzip`. Evidencia: `/tmp/r38/apache-headers.log`. Esto comprueba reglas en Apache, no la configuración particular del hosting.
- Capturas comparables en ATS, armado de texto completo, sin desplazar el puntero sobre la escena: `/tmp/r38-capturas/portada-antes-1440.png`, `portada-despues-1440.png`, `portada-antes-390.png`, `portada-despues-390.png`. Errores y catálogo: `404-1440.png`, `404-390.png`, `categoria-1440.png`, `categoria-390.png`, en la misma carpeta. Las posiciones, tipografía, CTA y composición se conservan; partículas y brillo tienen variación temporal propia de la animación.
- Paquete: `bash herramientas/empaquetar.sh --solo-app` desde la raíz, ZIP `herramientas/paquetes/app-20261110.zip`. Excluye `.env`, SQLite y `uploads`; incorpora `.htaccess`, posters, logos, vistas de error y build. `/tmp` es temporal: conservar JSON/capturas fuera del servidor si se necesitan para seguimiento.

Pendiente para el dueño: desplegar el ZIP, conservar el Cron existente, comprobar cabeceras en el dominio y repetir PSI cuando haya cuota. **Nada nuevo en `.env` y ninguna migración de R38.** No se tocó Cloudflare, producción, `../index.html`, `../sitio/` ni `../assets/`.

## R38b · Corrección del armador y cierre de mediciones

R38 se cortó por falta de cuota de Codex; Claude cerró la ronda a petición del dueño.

**Producto no retrocedió.** La fila "antes" de producto en `antes-local.log` corresponde a una ficha sin fotos (LCP de texto, 1.56 s). Con las mismas fotos en ambas bases (`antes-local/producto-*.json` frente a `despues*/producto-*.json`), el LCP simulado es de 2.63 s antes y de 2.70–2.74 s después, con el mismo elemento (la foto principal) y una diferencia dentro del ruido. Lo que más pesa en producto es el CSS bloqueante y Google Fonts (unos 1.2 s estimados).

**El armador sí retrocedió, y se corrigió.** Al reservar la altura del configurador (que quita el CLS de 0.80 de producción), el pie de página dejó de estar en el primer cuadro, y el candidato LCP pasó a ser:

- el emblema del loader, cuyo LCP simulado de imagen Lighthouse estima tarde;
- o el texto que pinta Vue, que depende de todo el JavaScript.

Además, R38 difería el montaje de Vue hasta `load` con imports dinámicos.

Corrección en `resources/views/site/builder.blade.php` y `resources/js/builder/main.ts`:

- `main.ts` vuelve a montar de inmediato con import estático, como antes de R38;
- el emblema del loader se dibuja en dos `<canvas>` (se ve igual) en lugar de `<img>`, y deja de competir como LCP;
- **texto servido en el HTML** (`section.lab-ssr`) con la descripción del armador y enlaces a PCs armadas y asesoría:
    - va encimado en posición absoluta (no mueve nada), con fuente del sistema para pintarse en el primer cuadro;
    - el loader lo quita al terminar si el configurador montó, y si no, queda como respaldo visible;
    - además, los buscadores leen texto real de la página.

Medición local, con el mismo servidor y método que R38 (3 corridas, mediana):

| Página               | Rendimiento antes → después | LCP simulado antes → después | CLS antes → después            | Nota                         |
| -------------------- | --------------------------- | ---------------------------- | ------------------------------ | ---------------------------- |
| Inicio               | 0.60 → 0.64                 | 1.71 → 1.74 s                | 0 → 0                          | TBT de unos 5,970 → 2,430 ms |
| Categoría            | 0.82 → 0.99                 | 1.71 → 1.71 s                | 0.33 → 0.016                   |                              |
| Producto (con fotos) | 0.96 → 0.96                 | 2.63 → 2.70 s                | 0 → 0                          | sin cambio real              |
| Arma tu PC           | 0.45 → 0.44                 | 3.96 → 3.98 s                | 0.008 → 0 (0.80 en producción) | LCP: `section.lab-ssr > p`   |
| Servicio             | 0.99 → 0.99                 | 1.56 → 1.56 s                | 0.03 → 0.03                    |                              |

Siguientes mejoras de velocidad, ya fuera de R38:

- servir las fuentes desde el propio sitio (sin Google Fonts bloqueante);
- en el armador, sacar el catálogo JSON (unos 500 KB sin comprimir) del HTML a una petición aparte con caché.

Verificación: `verify.sh` types, check, test (257 PHP, 92 JS) y build pasan, la base de desarrollo quedó intacta y se regeneró `app-20261110.zip`.

## R45 · slider inicial

13 de noviembre de 2026. Se revisaron los diffs del índice de R38/R38b y se recompiló el estado anterior a R45. El CSS del sitio sigue siendo bloqueante; el carrusel se inicializa al ejecutar su módulo. `load`, los dos cuadros y `requestIdleCallback` difieren únicamente el emblema 3D. No se adelantó ese trabajo ni se cambiaron el póster, las partículas, el diseño o el reloj del carrusel.

**Hallazgo reproducido:** `modes.css` oculta cada `.hero-slide` inactiva con `visibility: hidden`, una propiedad heredada que los hijos pueden sobrescribir. `hero-assembly.css` declara `visibility: visible` en `.assembly-piece.is-installing .assembly-pending`. Al cambiar de modo durante el primer armado, el texto «instalando…» de ATS permanece visible sobre RGB. Las dos pruebas de cambio temprano fallaron antes del arreglo con textos visibles de `['ats', 'rgb']`; pasan después. La captura anterior también registra el encimado visual durante ese cambio.

**Límite de la reproducción:** en las cargas frías ATS sin interacción no se observaron dos diapositivas visibles, con o sin limitación. Esto no demuestra que el defecto de carga reportado en producción tenga exclusivamente la causa anterior. Queda confirmar ese caso exacto después del despliegue en el navegador afectado; no se atribuye sin evidencia a CSS diferido ni a la espera del 3D.

**Corrección:** el `<head>` de la portada sirve una regla crítica para `.hero-slide:not(.is-active)`: `visibility: hidden; opacity: 0; pointer-events: none`. La opacidad del padre impide que sus descendientes se pinten aunque declaren otra visibilidad. La regla funciona antes de descargar los módulos y aun si falla el CSS externo. Se mantienen las cuatro diapositivas en la misma cuadrícula, reservando su geometría; no se usa `display: none` ni se cambia el contenido inicial ATS. JavaScript continúa tomando el control mediante `is-active`.

### Evidencia local y rendimiento

Servidor PHP de producción local en `127.0.0.1:8145`, build compilado, `APP_DEBUG=false`, caché y sesión en memoria. SQLite se copió mediante backup de una conexión de solo lectura a `/tmp/r45/database.sqlite`; el contenedor montó `database/` como solo lectura y usó exclusivamente la copia. El hash SHA-256 de desarrollo se comprobó intacto. No se ejecutaron migraciones sobre desarrollo ni `verify.sh migrate/all`.

- Capturas antes/después en 390×844 y 1440×900: `/tmp/r45/{before,after}-{390,1440}-{normal,slow}-{100,300,600,1000,1500,2500}.png` (48 archivos). `slow`: CPU ×4, latencia CDP 150 ms, descarga 1.6 Mibit/s y subida 750 Kibit/s; caché deshabilitada. Los tiempos solicitados se cuentan desde el commit de navegación. `/tmp/r45/{before,after}-capture.json` registra también los tiempos reales: bajo limitación, algunas peticiones de captura esperan al primer cuadro y llegan después del objetivo. No deben interpretarse los nombres como mediciones exactas del primer pintado. Las muestras con contenido muestran solo ATS en ambas series.
- Reproducción del encimado y su corrección: `/tmp/r45/before-early-switch.png` y `/tmp/r45/after-early-switch.png` (1440×900); registros de regresión `/tmp/r45/test-before.log` y `/tmp/r45/test-after.log`. El primero falla en ambas anchuras; el segundo pasa los seis casos. Los scripts de captura y medición están en `/tmp/r45/{capture,early-switch,measure}.mjs`.
- Lighthouse **13.6.0**, Chromium **157.0.8103.15** de Playwright, perfil móvil predeterminado (412×823, DPR 1.75), CPU ×4 y red simulada predeterminada. Mismo método de R38: tres navegaciones por versión, navegador nuevo y cerrado entre corridas, una corrida a la vez, sin cola artificial, control de memoria disponible ≥ 2 GB. Las series utilizadas para la tabla se ejecutaron sin otros navegadores de prueba. JSON completos en `/tmp/r45/{before,after}-lighthouse-{1,2,3}.json`; valores por corrida en `{before,after}-metrics.json` y medianas en `metrics.json` dentro de esa carpeta.

| Portada, mediana por métrica |   Antes | Después |
| ---------------------------- | ------: | ------: |
| Rendimiento                  |      65 |      66 |
| LCP simulado                 | 1.705 s | 1.705 s |
| CLS                          |   0.000 |   0.000 |
| TBT simulado                 | 2192 ms | 2096 ms |

TBT por corrida: antes 2397 / 2068 / 2192 ms; después 1940 / 2162 / 2096 ms. Se conserva CLS cero y no hay empeoramiento notable de TBT en esta comparación. No se declara cumplimiento del objetivo de 200 ms ni mejora de campo; siguen aplicando los límites de laboratorio local y WebGL por software de R38.

### Verificación

`bash ../.delegate/verify.sh types`, `check`, `test` y `build` pasan desde `sistema/`; Pint completo incluido en `test`, **275 pruebas PHP y 149 JavaScript**. Las **seis pruebas Playwright** de `tests/e2e/home-slider.spec.ts` verifican las dos anchuras con módulos detenidos durante 2.4 s, ausencia de CSS externo/módulos y cambios durante el primer armado. Cuentan texto realmente visible de todos los descendientes, incluyendo el panel, en lugar de confiar únicamente en `aria-hidden` o `is-active`. El servidor E2E usa su propia base desechable.

Archivos de R45: modificados `resources/views/site/pages/home.blade.php` y este documento; creado `tests/e2e/home-slider.spec.ts`; ninguno borrado. Sin paquetes nuevos, commits, edición de `.delegate/` ni cambios a producción. Pendiente: desplegar y confirmar la carga inicial reportada en el navegador afectado.

## R39 implementada

13 de noviembre de 2026. Nueva página pública Blade **`/pc-gamer`**: propuesta de PC gamer armadas/a la medida, envío a todo México y tienda en Plaza de la Tecnología, CDMX; hasta ocho equipos reales con piezas, precio público con IVA y disponibilidad; presupuestos derivados de esa selección con filtros de precio existentes o anclas para configuraciones; orientación 1080p/1440p, proceso de cotización/confirmación/armado/entrega, contacto desde ajustes y seis FAQs visibles.

Canonical propio con `Seo::url`, `index,follow`, Open Graph, JSON-LD `CollectionPage` + `ItemList`/`Product`/`Offer`, `BreadcrumbList` y `FAQPage`. El sitemap usa la última actualización de los equipos mostrados y sus piezas. Se unificó la visibilidad pública de equipos para excluir configuraciones con piezas ocultas, eliminadas o de categorías invisibles. Enlaces desde header/footer, portada (solo enlace), fichas de PCs/equipos y texto HTML del armador. Sin páginas nuevas por monto, juego o estado, ni cifras de FPS, reseñas o condiciones comerciales inventadas.

Se conserva el HUD del armador. La página no incorpora JS adicional; las fotos reales usan el componente de imágenes R38. Se precargan localmente las mismas fuentes Barlow/Chakra Petch, con sus licencias, exclusivamente en esta página. Método de medición móvil R38, capturas 390/1440, pruebas y archivos detallados en [R39](r39.md); evidencia en `/tmp/r39/`. Tres corridas móviles finales: medianas LCP **0.95 s**, CLS **0**, TBT **1 ms**; rendimiento/accesibilidad/SEO de Lighthouse **100/100/100**. Son datos de laboratorio local; no métricas de campo.

**Datos pendientes:** las PCs de catálogo locales no tienen fotos y los equipos por resolución están en borrador; no se inventaron imágenes ni se publicaron equipos. Se muestran tarjetas compactas con «Fotografía pendiente»; 1080p/1440p llevan al armador hasta contar con la ficha publicada correspondiente. Completar fotos y datos de piezas desde el portal.

**Incidente de verificación:** el primer servidor de vista previa descartó las variables de aislamiento y algunas solicitudes GET generaron sesiones/caché en desarrollo. Se detuvo y corrigió con `serve --no-reload`; las tablas de catálogo se compararon sin cambios contra la copia previa. El detalle y la evidencia están en [R39](r39.md#incidente-de-aislamiento-detectado-y-corregido). No se corrieron migraciones ni semillas.

**Pendiente del dueño después del despliegue:** en Search Console inspeccionar y pedir indexación de `/pc-gamer`, comprobar sitemap y validar schema en el dominio; en el Perfil de Negocio enlazar la página; solicitar reseñas reales. Revisar clics y cotizaciones útiles después de publicar; estas verificaciones técnicas no acreditan indexación ni resultados de posicionamiento.

## R47 · animación del fondo

13 de noviembre de 2026. Se comparó `HEAD` (`eee6384`) con el estado recibido de R38/R38b/R45. La referencia se extrajo con `git archive` a `/tmp/r47/head-app/`, con build propio; no se cambió el índice de Git. Laravel sirvió builds compilados con `APP_ENV=production`, `APP_DEBUG=false`, caché y sesión en memoria, en 8147 (HEAD), 8149 (antes, reconstruido desde el índice) y 8148 (después). Las bases SQLite de `/tmp/r47/` se reconstruyeron copiando exclusivamente tablas de catálogo público desde una conexión SQLite de solo lectura; los costos se pusieron en cero y las tablas operativas quedaron vacías. Cada réplica usa su propia copia y sesión/caché en memoria. Se comprobó el SHA-256 de la base de desarrollo antes/después. No se ejecutaron migraciones sobre ella. La evidencia de la sesión interrumpida ya no estaba disponible: se regeneró en esta continuación.

### Causas comprobadas

- R38 sustituyó `uAssemble: reduced ? 1 : 0` por `1` y eliminó el tween de 3.2 s: el emblema aparecía ensamblado y se perdió la animación de entrada. El movimiento posterior seguía existiendo, más discreto y limitado a 30 FPS en `lowPower`.
- El montaje esperaba `window.load`, dos cuadros y `requestIdleCallback` con timeout de 2 s. Una imagen pendiente impide llegar a `load`: se reprodujo que las dos pruebas de arranque fallan con el build anterior. El póster puede permanecer indefinidamente por esa dependencia; no se observó un fallo de WebGL en la visita de producción.
- Un `IntersectionObserver` pausaba el render al salir `.hero` de pantalla, aunque `#scene` es un fondo fijo. Se comprobó `data-animation-state="paused"` al bajar más allá del hero en ambas anchuras; HEAD continúa renderizando. Esto interrumpe la dispersión y el movimiento detrás del catálogo.
- El bloom de `lowPower` calculaba el halo a media resolución. Se restaura la resolución de HEAD. **Los límites de partículas y la selección de `lowPower` ya eran iguales en HEAD**: 2,800 en celular, 4,200 en otros equipos de bajo consumo y aproximadamente 11,000 en escritorio; no se aumentaron arbitrariamente.
- Revisión adicional de los diffs públicos de CSS/JS: no se encontró otra animación de fondo eliminada. La línea del encabezado, el barrido al cambiar de modo y los fondos CSS se conservaban. No se reintrodujo el fondo del armador.

Visita de solo lectura a `https://techcomputer.com.mx/`: `emblem-ready` a **2.483 s**, `load` a **2.136 s**, 11,001 partículas, posprocesado completo y sin errores de consola. Es una muestra de escritorio, no prueba de ausencia del problema en otros dispositivos. Registro y captura: `/tmp/r47/probe.json` y `probe-production.png`.

### Corrección

El módulo se solicita después de dos cuadros del primer pintado, sin esperar imágenes ni inactividad. El bloom se importa dentro del mismo árbol del módulo para evitar su segunda cascada de descarga. Vuelven el armado de 3.2 s, el render a la frecuencia original, el brillo completo y el pulso al regresar a ATS; se conservan las posiciones, shaders, paletas, densidad y DPR de HEAD. Solo se pausa al ocultar la pestaña. `prefers-reduced-motion` mantiene un render estático, y el póster sigue disponible si falla WebGL. El póster desaparece mediante una transición de opacidad de 450 ms después del primer render correcto, sin modificar geometría ni desplazar contenido.

No se editaron el hero, sus textos, las reglas de R45 ni `resources/js/builder/*` / `resources/views/site/builder.blade.php`. El diff del armador se conservó y se comparó byte por byte al terminar.

### Evidencia visual y medición

Las series `head-*`, `before-*` y `after-*` de `/tmp/r47/` cubren 1440×900 y 390×844, entrada y scroll hasta pasar `#que-hacemos`. El runner solicita una captura cada 500 ms durante 10 s; los JSON `*-capture.json` registran también los tiempos reales de captura, porque el render por software puede demorar muestras. En las capturas finales, el primer render correcto llegó a **1.157 s** en escritorio y **1.104 s** en celular (antes: 1.445 s y 1.185 s, sin el armado de entrada). Los PNG de entrada permiten comparar armado, posición y brillo; los de scroll muestran la dispersión y el estado de render. No se comparan como regresión los cambios del hero y encabezado entre HEAD y las rondas posteriores que ya estaban presentes al iniciar R47.

Medición con el método de R38: Lighthouse 13.6.0, Chromium 157 de Playwright, perfil móvil predeterminado (412×823, DPR 1.75), CPU ×4 y red simulada predeterminada. Tres navegaciones por versión, una a la vez, navegador nuevo y cerrado entre corridas, sin otros navegadores de pruebas ni cola artificial; control de memoria disponible ≥ 2 GB. JSON completos en `/tmp/r47/{before,after}-lighthouse-{1,2,3}.json`. Los valores son medianas locales por métrica; no son PSI, CrUX ni mediciones de un teléfono real.

| Portada móvil |     LCP | CLS |     TBT | Rendimiento / accesibilidad / SEO |
| ------------- | ------: | --: | ------: | --------------------------------- |
| Antes de R47  | 1.776 s |   0 | 2446 ms | 65 / 100 / 100                    |
| Con R47       | 1.776 s |   0 | 6657 ms | 62 / 100 / 100                    |

TBT por corrida: antes **2302 / 2446 / 2808 ms**; después **5341 / 6657 / 49999 ms**. El LCP queda prácticamente igual y el CLS sigue en cero. La mediana de TBT aumenta de **2.446 s a 6.657 s** al adelantar el montaje, recuperar el armado, renderizar a la frecuencia de HEAD y restaurar el bloom completo. Se priorizó recuperar esa animación, como pide R47; el laboratorio local con WebGL por software no cumple el objetivo de TBT ≤ 200 ms de R38. No se extrapolan estos resultados al rendimiento de un teléfono físico. La tercera corrida final llegó a **49,999 ms** de TBT, sin `runWarnings` ni `runtimeError` de Lighthouse. Se conserva en la muestra: evidencia una variabilidad grande del laboratorio y la mediana no debe interpretarse como un valor estable. La auditoría agrupa la mayor parte del tiempo principal en `Other`; no se atribuye todo ese tiempo a ejecución JavaScript ni se descarta esa corrida para mejorar el resultado.

### Verificación y archivos

Playwright del emblema: seis casos, en 1440×900 y 390×844, verifican arranque en ≤ 3 s con `load` bloqueado e `idle` que nunca responde; canvas montado y cambio entre capturas separadas 500 ms; cuatro paletas; movimiento/dispersión fuera del hero; movimiento reducido y póster sin WebGL. La misma prueba de arranque falla en ambas anchuras contra el build anterior (`/tmp/r47/test-before.log`). Los seis casos del slider R45 también pasan (`slider-after.log`).

En la copia inicial del árbol pasan los verificadores `types`, `check`, `test` y `build`: 149 pruebas JavaScript y 294 PHP. `check` y `test` se ejecutaron con una copia idéntica de `verify.sh` sobre la réplica temporal porque incluyen formateadores globales; así no escriben en archivos del chatbot en trabajo paralelo. La primera suite PHP en esa réplica falló por faltar `storage/app`, necesario para el CSV temporal de `HardwareTest`; se creó el directorio en `/tmp`, sin cambiar código, y la suite completa pasó. Logs y scripts en `/tmp/r47/`. La validación final sobre el build del proyecto también pasa los **12 casos Playwright** y las **294 pruebas PHP**; el arranque con `load` bloqueado fue **487 ms** y **390 ms**. Reporte con adjuntos y tiempos en `playwright-final.json`. `npm run check` sobre el árbol compartido quedó con formato pendiente exclusivamente en `resources/css/assistant-fab.css`, `resources/css/assistant.css` y `docs/r48-asistente.md`, incorporados por el trabajo paralelo del chatbot; se dejaron intactos. Los archivos R47 pasan formato y lint. La revisión final de tipos y build también pasa; Pint en modo de comprobación pasa los 227 archivos PHP sin modificar código.

Archivos R47: modificados `resources/js/site/emblem.js`, `resources/js/site/emblem-bloom.js`, `resources/js/site/pages/home.js`, `resources/css/site-performance.css` y este documento; creado `tests/e2e/home-emblem.spec.ts`; ninguno borrado. Sin cambios al chatbot, al armador, al índice Git o a `.delegate/`; sin dependencias nuevas del proyecto ni commits. Pendiente después del despliegue: confirmar el arranque en el dispositivo donde se reportó el problema y contrastar rendimiento de campo.

## R50 · piloto HUD suave

Piloto visual sobre la identidad gamer existente: tokens, encabezado, tarjetas compartidas (incluidas las de `/pc-gamer`), secciones bajo el hero y asistente. No se modifican el emblema, póster, slider, lógica del chat, armador ni portal. Detalle de aplicación y fase 2 en [r50.md](r50.md).

### Método y aislamiento

Se repite el método local de R38/R47: **Lighthouse 13.6.0**, **Chromium 157 de Playwright**, móvil predeterminado **412×823, DPR 1.75**, CPU **×4** y red simulada predeterminada (RTT 150 ms, 1,638.4 Kbit/s). Tres navegaciones por URL y versión, secuenciales; navegador y perfil nuevos en cada corrida, cerrados antes de la siguiente. El runner exige memoria disponible ≥ 2 GB. Sin otros navegadores de capturas/pruebas durante las mediciones, ni cola artificial de recursos. Build compilado, `APP_ENV=production`, `APP_DEBUG=false`, caché y sesión en memoria.

Antes: copia del árbol recibido con build propio, puerto 8150. Después: árbol del piloto, puerto 8151. Las dos bases SQLite temporales tienen el mismo catálogo público, excluyen tablas operativas y anulan costos. El router rechaza una base distinta de `/r50/before.sqlite` o `/r50/after.sqlite`; el directorio de la base de desarrollo está montado de solo lectura. No se ejecutan migraciones ni seeds contra desarrollo. Se conserva y verifica su SHA-256, además de los archivos protegidos del armador y portal.

Los scripts, doce JSON completos y datos individuales/medianas están en `/tmp/r50/`: `prepare.py`, `serve.sh`, `router.php`, `measure.mjs`, `{before,after}-{home,category}-lighthouse-{1,2,3}.json`, `*-metrics-runs.json`, `*-metrics.json`. El `README.md` temporal explica cómo reproducirlo.

Se reutilizan las bibliotecas extraídas en R47 (`LD_LIBRARY_PATH=/tmp/r47/lib/usr/lib/x86_64-linux-gnu`) y sus herramientas Lighthouse, sin instalar paquetes en sistema ni añadir dependencias al proyecto. Chromium está en `/home/tit/.cache/ms-playwright/chromium-1252/chrome-linux64/chrome`. Se fijan `XDG_CONFIG_HOME=/tmp/r50/chrome-config` y `XDG_CACHE_HOME=/tmp/r50/chrome-cache` para escribir únicamente en temporales. En chrome-launcher se repite `--user-data-dir` con la ruta Linux explícita, evitando su conversión automática a UNC en WSL.

### Resultados

Medianas locales por métrica, sin redondear puntajes por corrida:

| URL                         | Versión | Performance |      LCP |     CLS |       TBT | Accesibilidad |
| --------------------------- | ------- | ----------: | -------: | ------: | --------: | ------------: |
| `/`                         | Antes   |          59 | 1,767 ms |       0 | 19,101 ms |           100 |
| `/`                         | Después |          62 | 1,778 ms |       0 |  7,301 ms |           100 |
| `/tienda/tarjetas-de-video` | Antes   |          79 | 5,329 ms | 0.01629 |      0 ms |            98 |
| `/tienda/tarjetas-de-video` | Después |          79 | 5,406 ms | 0.01835 |      0 ms |            98 |

La portada conserva CLS **0** en las seis navegaciones. Categoría permanece cerca de cero: diferencia de **0.00206** en la mediana, sin cambios de contenido ni reserva de imagen. La categoría conserva su TBT **0**; la portada no empeora la mediana de TBT. LCP cambia +11 ms en inicio y +77 ms en categoría.

**Límite de interpretación:** el TBT de inicio varía mucho en este Chromium virtualizado con WebGL por software: antes **21,801 / 19,101 / 10,017 ms**; después **7,301 / 13,353 / 5,690 ms**. La animación del emblema se mantiene completa y sigue siendo costosa en este laboratorio. La disminución de la mediana no demuestra una mejora de ese tamaño en hardware real; estas cifras tampoco son PSI ni CrUX. Se reportan las corridas completas para hacer visible esa variación. La corrección final del color base opaco del asistente solo afecta su CSS diferido, que no se descarga durante estas navegaciones. No hay regresión notable en las métricas comparadas, pero no se promete un TBT bajo en un teléfono a partir de este entorno.

Lighthouse conserva accesibilidad 100/98; la observación de categoría es el salto preexistente de h1 a h3 en nombres de tarjetas, fuera del cambio de presentación. No se detectan fallos de contraste en estas dos páginas con ATS. Los estados y modos adicionales se revisan con capturas y pruebas de navegador; una puntuación automatizada no certifica toda la accesibilidad del sitio.

### Capturas y regresión

`/tmp/r50/README.md` enumera **72 capturas finales antes/después**, ATS/RGB a 390×844 y 1440×900: portada arriba y a media página, riel, soporte, categoría, `/pc-gamer` arriba/con tarjetas, encabezado (menú abierto en celular) y conversación simulada con `page.route('**/asistente/mensaje', …)`. Las comprobaciones de layout no encuentran desbordes horizontales en esas vistas. `review-1/` conserva la primera iteración; se corrigieron la herencia de transparencia y la integración del fondo blanco de las fotos antes de medir.

Se añaden casos Playwright para radios, ausencia de desenfoque, foco visible y ausencia de desborde en los cuatro modos a ambas anchuras, más movimiento reducido y confirmación de cierre. Se conserva íntegra la suite del asistente, slider, emblema y POS. Los verificadores se ejecutan individualmente (`types`, `check`, `test`, `build`); no se usa `migrate` ni `all`. Logs de comprobaciones en `/tmp/r50/`.

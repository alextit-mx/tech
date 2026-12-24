# Encargo R45: el slider principal de la portada se encima al cargar

## Problema real (producción, después de subir R38)
En la portada (`/`), al cargar, el slider/hero principal se ve mal un instante: parece que carga tarde el CSS o el
JS y queda **texto de una diapositiva encima de otra**. Al pasar la primera diapositiva ya se ve normal. Solo pasa al
inicio, pero se nota y da mal aspecto. Antes de R38 no pasaba.

## Lee primero
- `sistema/docs/seo-auditoria.md`, secciones "R38 implementada" y "R38b" (qué se cambió y por qué).
- `resources/views/site/pages/home.blade.php`, `resources/views/site/partials/banners.blade.php`,
  `resources/views/layouts/site.blade.php`, `resources/css/site-performance.css`, `resources/css/site*.css`,
  `resources/js/site/carousel.js`, `resources/js/site/pages/home.js`, `resources/js/site/main.js`.
- Usa `git diff --cached -- <archivo>` para ver lo que cambió R38 en cada uno.

## Qué hacer
1. **Reproduce** con Playwright (skill `playwright-cli` o el Playwright del proyecto) contra un servidor local con una
   copia temporal de la base (nunca la de desarrollo): capturas de la portada a ~100, 300, 600, 1000, 1500 y 2500 ms,
   en 390×844 y 1440×900, con y sin limitación de CPU/red (p. ej. CPU 4× y "Fast 3G" por CDP). Identifica la causa
   exacta: por ejemplo, diapositivas visibles antes de que el JS del carrusel inicialice, CSS movido a carga diferida
   o una inicialización retrasada (idle/requestIdleCallback).
2. **Corrige** para que desde el primer cuadro solo se vea la diapositiva inicial, completa y con su texto, sin
   encimarse, aunque el JS tarde. Preferible: que el estado inicial correcto venga del HTML/CSS servido (p. ej. las
   diapositivas no activas ocultas por CSS crítico hasta que el carrusel tome el control) y no dependa del JS.
3. **Sin perder R38:** CLS de la portada ≈ 0, el emblema/hero se ve igual y el TBT no empeora de forma notable.
   Mide antes y después con el mismo método de R38 y anota los números en `docs/seo-auditoria.md` (sección nueva
   "R45 · slider inicial").
4. Prueba automatizada (Feature o Playwright) que falle si al cargar se ven a la vez textos de más de una
   diapositiva.

## Terminado cuando
- Capturas antes/después en `/tmp/r45/` y descritas en tu reporte (rutas).
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.

## No hagas
- No cambies el diseño del hero ni de las diapositivas; la portada con el emblema de partículas se queda.
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

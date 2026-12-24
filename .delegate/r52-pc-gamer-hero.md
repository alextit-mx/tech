# Encargo R52: hero de `/pc-gamer` "mil veces más impactante" con imagen y movimiento

## Objetivo (pedido del dueño)
La página `/pc-gamer` debe impactar desde el primer segundo, con un fondo con **movimiento** que represente la
identidad gamer. El dueño aportó la imagen `sistema/resources/img-src/pc-gamer-hero.png` (2061×763):
- gabinete gamer con ventiladores rojos a la derecha;
- humo rojo y un láser diagonal;
- piso reflejante y el lado izquierdo oscuro, libre para el texto.

Úsala como base del hero y dale vida.

## Lee primero
- `CLAUDE.md` (identidad gamer HUD + el lenguaje "HUD suave" del piloto R50: `resources/css/tokens.css`,
  `hud-soft.css`, `docs/r50.md`).
- `resources/views/site/pages/pc-gamer.blade.php`, `resources/css/pc-gamer.css`, `docs/r39.md` (SEO,
  rendimiento y pruebas de `/pc-gamer`), `tests/Feature/PcGamerTest.php`.
- Skills en `/mnt/c/Users/tit/.claude/skills/`: `taste-skill` (ciclo de capturas y calidad), `awesome-design-md`
  (referencias como NVIDIA o PlayStation), `ui-ux-pro-max`, `web-design-guidelines`; capturas con playwright.

## Qué hacer
1. **Imagen optimizada:** genera variantes AVIF y WebP (p. ej. 768, 1280, 1920 y 2560 de ancho) en `public/img/`
   con nombres claros. Usa `<picture>` con `srcset`/`sizes` correctos, `fetchpriority="high"` y `preload` de la
   variante adecuada. No publiques el PNG original.
2. **Composición:**
   - escritorio: texto, H1 y CTAs a la izquierda (zona oscura) y el gabinete visible a la derecha;
   - celular (390): el gabinete arriba o detrás con degradado para que el texto sea legible; nada importante
     recortado.
   El panel actual "Elige cómo empezar" (`.gamer-console`) no debe tapar el gabinete: muévelo debajo del hero o
   intégralo como una franja de 3 tarjetas de vidrio superpuestas al borde inferior.
3. **Movimiento** (ligero, con CSS/SVG y, como máximo, un canvas pequeño):
   - leve paralaje o zoom lento de la imagen (con el scroll o el mouse en escritorio);
   - el **láser** recorriendo la diagonal con un destello;
   - **humo** que se desplaza suavemente (capas de degradados o neblina);
   - **chispas o brasas** que suben, con un límite de partículas;
   - **pulso de brillo en los ventiladores**.
   Para que los brillos coincidan con la imagen en todos los tamaños, usa un SVG superpuesto con el mismo
   `viewBox` (2061×763) y `preserveAspectRatio="xMidYMid slice"` (equivalente a `object-fit: cover`). Entrada del
   texto con un reveal tipo HUD (escaneo o glitch sutil) y CTAs con brillo. Todo con criterio: impactante sin
   recargar.
4. **Modos de color:** en ATS se ve como la imagen. En Frost, Amber y RGB adapta el rojo de la imagen y de los
   brillos al modo (p. ej. `filter: hue-rotate()` solo sobre la imagen y los efectos; en RGB, un ciclo lento). El
   negro y el gris del gabinete no deben cambiar de forma fea.
5. **Accesibilidad y rendimiento:**
   - `prefers-reduced-motion`: imagen fija, sin partículas ni recorridos;
   - pausa las animaciones con la pestaña oculta o el hero fuera de pantalla;
   - contraste AA del texto sobre la imagen; `alt` vacío en la imagen decorativa (el H1 ya describe);
   - CLS ≈ 0; LCP móvil simulado ≤ 2.5 s (método R38/R39) y TBT bajo. Anota antes y después en `docs/r39.md` →
     "R52 · hero animado".
6. No cambies textos, H1, title, description, JSON-LD ni el resto de secciones salvo lo necesario para la nueva
   composición. Las pruebas de `PcGamerTest` deben seguir pasando; agrega una que verifique `<picture>` con AVIF y
   WebP y el `preload`.

## Entrega
- Capturas en `/tmp/r52/` a 390×844, 768×1024, 1440×900 y 1920×1080 (modos ATS y RGB), y un GIF o secuencia de 6
  cuadros del movimiento en 1440 para revisar.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y las pruebas Playwright existentes siguen
  pasando.

## No hagas
- No toques la portada, el armador ni el portal. No corras `verify.sh migrate` ni `all`; no escribas en la base de
  desarrollo. No hagas commit. No edites `.delegate/`.

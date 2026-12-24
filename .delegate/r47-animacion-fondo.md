# Encargo R47: regresar la animación del fondo del sitio (emblema de partículas)

## Problema real (producción)
El dueño reporta que **se perdió la animación del fondo del sitio**. Él solo había pedido cambiar el fondo de
**Arma tu PC** (R31b: quitar los cuadritos de partículas del 3D del armador porque se veía cargado y frenaba la
animación de componentes). Ese cambio del armador se queda. Lo que debe volver es la animación del sitio público.

En el último commit (`HEAD`, eee6384), la portada montaba el emblema ATS de partículas en `<canvas id="scene">`
(fijo, detrás de todo, `mix-blend-mode: screen`) **de inmediato**: `home.js` llamaba
`mountEmblem({ canvas: #scene, src: '/img/ats-emblema.png', scatterTrigger: '#que-hacemos', reduced, mobile })`.
Las partículas se arman, flotan, se dispersan al hacer scroll hacia `#que-hacemos` y cambian de color con los modos
(ATS, RGB, Frost, Amber). En R38 (velocidad) se agregó un póster fijo (`.emblem-poster`) y el 3D se difiere hasta
`load` + dos cuadros + `requestIdleCallback`; también cambió `emblem.js` (cantidad de partículas en `lowPower`,
bloom en `emblem-bloom.js`). Desde entonces el dueño no ve la animación.

## Lee primero
- `git diff HEAD -- sistema/resources/js/site/pages/home.js sistema/resources/js/site/emblem.js
  sistema/resources/js/site/emblem-bloom.js sistema/resources/views/site/pages/home.blade.php
  sistema/resources/css/site-performance.css sistema/resources/css/site.css sistema/resources/css/modes.css`
- `sistema/docs/seo-auditoria.md` (R38, R38b, R45) para entender por qué se difirió.
- Busca también en `git diff HEAD` cualquier otra animación de fondo del sitio público que se haya quitado o
  desactivado (CSS `animation`, `@keyframes`, canvas, `prefers-reduced-motion`, clases `lowPower`/`no-webgl`).

## Qué hacer
1. **Compara visualmente** `HEAD` contra el estado actual: levanta ambos (p. ej. `git worktree` de `HEAD` en `/tmp`,
   con su propio build) contra una copia temporal de la base, y graba una secuencia de capturas (cada 500 ms durante
   10 s, y otra haciendo scroll hasta `#que-hacemos`) en 1440×900 y 390×844. Si hay red, revisa también
   `https://techcomputer.com.mx/` (si aparece `emblem-ready` en `<html>`, errores de consola, cuánto tarda).
2. **Encuentra la causa exacta** (no arranca, arranca demasiado tarde, se queda en el póster, muy pocas partículas,
   sin bloom, sin movimiento, sin dispersión, modo `lowPower` aplicado de más, etc.).
3. **Corrige** para que la animación se vea **como en `HEAD`**: mismas partículas, brillo, movimiento, dispersión al
   hacer scroll y colores por modo, tanto en escritorio como en celular. Puede conservarse el póster para el primer
   pintado, pero la animación debe arrancar de forma confiable y pronto (≈ 1 s después de cargar, sin depender de
   que el navegador quede inactivo) y la transición póster → partículas no debe brincar.
4. **Si aparece otra animación de fondo del sitio** que se haya quitado sin que el dueño lo pidiera, regrésala
   también y repórtalo.
5. **No toques el fondo de Arma tu PC** (`resources/js/builder/*`, `builder.blade.php`): queda como en R31b.
6. Mantén la corrección del slider de R45 (diapositivas inactivas ocultas) y CLS ≈ 0. Mide portada antes/después con
   el método de R38 y anota los números en `docs/seo-auditoria.md` → "R47 · animación del fondo". Si la animación
   completa sube el TBT, prioriza que se vea como en `HEAD` y explica el costo.
7. Prueba Playwright: tras cargar la portada, el canvas `#scene` está montado, `emblem-ready` aparece en ≤ 3 s y el
   contenido del canvas cambia entre dos capturas separadas 500 ms (hay movimiento).

## Terminado cuando
- Capturas antes/después en `/tmp/r47/` descritas en tu reporte.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y Playwright pasa.

## No hagas
- No cambies el diseño del sitio, el hero ni el armador. No corras `verify.sh migrate` ni `all`; no escribas en la
  base de desarrollo. No hagas commit. No edites `.delegate/`.

# Encargo R50: piloto de rediseño "HUD + suave" (chat, encabezado, tarjetas y portada)

## Contexto y decisión del dueño
El dueño siente el sitio "muy cuadrado", con poca sensación gamer y premium. Eligió la dirección **"Mezcla HUD + suave"**:
conservar la identidad actual (vidrio oscuro, rojo con brillo, Chakra Petch + Barlow, lenguaje HUD de Arma tu PC,
modos de color ATS/RGB/Frost/Amber con `var(--red)`), pero **sin tanto recuadro**: esquinas suavizadas, más brillo,
profundidad (sombras, luces, capas) y movimiento sutil. **No** es una dirección nueva: un rediseño anterior del
catálogo con otra estética se rechazó y se revirtió. La portada con el emblema de partículas se queda.

Es un **piloto**: el dueño revisará capturas y, si lo aprueba, en otra ronda se extiende a todo el sitio. Por eso
deja el lenguaje en **tokens reutilizables**.

## Lee primero
- `CLAUDE.md` (identidad gamer obligatoria) y las skills en `/mnt/c/Users/tit/.claude/skills/`:
  - `taste-skill`: úsala para la revisión de calidad y el ciclo de capturas, **sin** elegir una dirección nueva del
    catálogo;
  - `awesome-design-md`: referencias de profundidad, brillo y radios (NVIDIA, PlayStation u otras marcas
    gamer/premium que tenga);
  - `ui-ux-pro-max` y `web-design-guidelines` (accesibilidad y UX);
  - capturas con `.claude/skills/playwright-cli/` o el Playwright del proyecto.
- Estilos: `resources/css/site.css` (variables), `site-design.css`, `header.css`, `catalog-hud.css`, `shop-hero.css`,
  `modes.css`, `assistant.css`, `assistant-fab.css`; `resources/js/builder/builder.css` (referencia del HUD).
- Vistas: `layouts/site.blade.php` (encabezado, pie, botón del asistente), `site/partials/product-card.blade.php`,
  `site/partials/build-card.blade.php`, `site/partials/rail.blade.php`, `site/pages/home.blade.php` y
  `resources/js/site/assistant.js` (solo el marcado del panel).

## Alcance del piloto
1. **Tokens "HUD suave"** en un archivo nuevo (p. ej. `resources/css/tokens.css`, importado primero):
   - escala de radios (p. ej. 8 / 12 / 18 / 999);
   - elevaciones (sombras en capas) y brillos (glow) derivados de `var(--red)`;
   - bordes con degradado de luz, superficies de vidrio (opacas o casi, sin `backdrop-filter` costoso);
   - duraciones y curvas.
   Todo lo nuevo los usa.
2. **Asistente (panel y botón flotante):** que deje de verse cuadrado: radios suaves, borde de luz, cabecera con
   brillo, burbujas redondeadas, chips tipo píldora, compositor con brillo al enfocar. Conserva:
   - las clases y atributos que usa `tests/e2e/assistant.spec.ts`;
   - los botones **minimizar** (`data-minimize`) y **terminar** (`data-close` con la confirmación
     `.assistant-confirm`);
   - el aviso de inactividad (`.assistant-msg.is-system`), el panel opaco y la lógica de `assistant.js` (solo
     cambia marcado y clases de presentación);
   - el botón flotante minimizable (`.assistant-dock`, `data-assistant-collapse`).
3. **Encabezado:** barra con profundidad, navegación con indicador luminoso suave, buscador y botones con radios y
   brillo, menú de celular más pulido.
4. **Tarjetas de producto y de equipo** (catálogo, rieles de la portada, `/pc-gamer`): imagen con pozo iluminado,
   radios, elevación y brillo al pasar el mouse, precio y chip de disponibilidad más premium.
5. **Portada:** secciones bajo el hero (rieles, departamentos, soporte, CTA) con el nuevo lenguaje. **No toques** el
   emblema de partículas, el póster ni la estructura del hero/slider: deben seguir pasando
   `tests/e2e/home-slider.spec.ts` y `home-emblem.spec.ts`.

## Reglas
- Sin cambios de textos, contenido, rutas ni lógica. Sin `backdrop-filter` en elementos grandes ni animaciones
  permanentes costosas. Respeta `prefers-reduced-motion`, contraste AA, foco visible y objetivos táctiles de 44 px.
  Funciona en los 4 modos de color y a 390 y 1440 px, sin desbordes horizontales.
- **Rendimiento:** CLS de portada y categoría ≈ 0 y sin empeorar el TBT de forma notable. Mide con el método de R38 y
  anota los números en `docs/seo-auditoria.md` → "R50 · piloto HUD suave".
- No toques Arma tu PC (`resources/js/builder/*`, `builder.blade.php`) ni el portal (`resources/js/pages/admin/*`).

## Entrega
- Capturas **antes y después** en `/tmp/r50/` a 390×844 y 1440×900:
  - portada (arriba y a media página);
  - una categoría con tarjetas;
  - `/pc-gamer`;
  - el encabezado con el menú de celular abierto;
  - el chat abierto con conversación (simula `/asistente/mensaje` con `page.route`).
  En los modos ATS y RGB. Incluye un `README.md` en esa carpeta con la lista.
- `sistema/docs/r50.md`: qué cambió, los tokens y cómo extenderlo al resto del sitio en la fase 2.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y `npx playwright test` pasa completo (con el
  Chromium de Playwright; bibliotecas y método en `docs/seo-auditoria.md` R47).

## No hagas
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

# Encargo R49: rediseño premium y gamer del asistente (chat)

## Objetivo
El dueño quiere el chat del asistente "más gamer, más top, más premium". Hoy funciona bien pero se ve sencillo.
Rediséñalo como una pieza estrella del sitio, **extendiendo el lenguaje HUD de Arma tu PC**: vidrio oscuro, esquinas
cortadas, rojo con brillo, Chakra Petch para lo técnico y Barlow para leer. No inventes una dirección nueva. Usa
`var(--red)` y las variables del sitio, para que respete los modos de color (ATS, RGB, Frost, Amber).

## Lee primero
- `CLAUDE.md` (identidad gamer obligatoria) y las skills en `/mnt/c/Users/tit/.claude/skills/`: `taste-skill`,
  `ui-ux-pro-max`, `web-design-guidelines`; capturas con `.claude/skills/playwright-cli/` o el Playwright del proyecto.
- `resources/css/assistant.css`, `resources/css/assistant-fab.css`, `resources/js/site/assistant.js`,
  el botón `.assistant-fab` en `resources/views/layouts/site.blade.php`, `resources/css/site.css` (variables),
  `resources/js/builder/builder.css` (lenguaje HUD de Arma tu PC) y `tests/e2e/assistant.spec.ts`.

## Qué puedes cambiar
- **Solo presentación:** los dos CSS del asistente, el marcado del panel, las tarjetas, la cotización, el indicador
  de escritura y los chips en `assistant.js`, y el marcado del botón flotante en el layout.
- **Ideas** (elige con criterio, sin recargar):
  - encabezado tipo consola con LED "En línea" y emblema ATS pequeño (`/img/ats-emblema.png`);
  - textura sutil de malla o scanlines, borde con brillo, apertura del panel como "arranque" desde la esquina;
  - burbujas con esquina cortada; la del asistente con barra de acento y etiqueta;
  - tarjetas de producto con pozo de imagen, precio en Chakra Petch y disponibilidad como chip de color (verde,
    ámbar o gris, como `.stock` del sitio, mapeando el texto "Entrega inmediata" / "Disponible en 24 horas" /
    "Sobre pedido");
  - armado sugerido como filas HUD de componentes y la cotización como "ticket" destacado con el folio grande;
  - indicador de "procesando" animado, barra de escritura con marco HUD y botón de enviar contundente;
  - botón flotante premium con anillo de pulso y brillo que barre de vez en cuando.
- Respeta `prefers-reduced-motion`, contraste AA, foco visible, áreas táctiles ≥ 44 px y celular a pantalla casi
  completa con áreas seguras. El panel debe ser **opaco**: no se debe ver la página detrás.
- **Rendimiento:** nada de `backdrop-filter` ni animaciones costosas permanentes. El chat sigue cargándose solo al
  abrirlo; el botón flotante debe seguir siendo CSS ligero.

## No cambies
- La lógica: `api()`, `safeUrl()`, `format()`/`inline()` (escape del HTML: el texto de la IA nunca debe insertar
  HTML), el historial, el reinicio, el campo trampa, `data-lenis-prevent` y el `stopPropagation` de rueda/touch,
  el foco y la tecla Escape.
- PHP, rutas, `tests/Feature/*` ni otros estilos del sitio.
- Si cambias clases que usa `tests/e2e/assistant.spec.ts`, actualiza la prueba sin quitar lo que verifica
  (escape del HTML, tarjetas, folio, enlace "Descargar PDF", scroll con la rueda en la portada).

## Entrega
- Capturas en `/tmp/r49/` a 390×844 y 1440×900: botón cerrado, panel abierto con bienvenida y chips, y conversación
  con tarjetas, armado y cotización (simula `/asistente/mensaje` con `page.route`, como el e2e). Al menos en los modos
  ATS y RGB.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y `npx playwright test assistant` pasa
  (con Chromium de Playwright; si faltan bibliotecas, `/tmp/r47/lib` y el método documentado en
  `docs/seo-auditoria.md` R47).
- Reporta los archivos cambiados.

## No hagas
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

# Encargo R54: piloto del rediseño del portal interno (/admin)

## Decisión del dueño
Quiere el portal **100 % más moderno, fácil, entendible y manejable**, muy "Vue": reactivo, con muchas animaciones,
**pero sin saturar ni entorpecer la fluidez**. Eligió:
- **Estilo: marca Tech, sobria.** El mismo rojo (`var(--red)`) y el lenguaje "HUD + suave" del sitio (R50:
  `resources/css/hud-soft.css`, `tokens.css`; vidrio, profundidad, esquinas suavizadas), pero **más limpio para
  trabajar 8 horas**: superficies tranquilas, el brillo rojo solo en foco, selección y acciones principales. Chakra
  Petch solo en títulos y cifras; el texto y las tablas en una sans legible (la que ya usa el portal o Barlow).
  Conserva el modo claro/oscuro por usuario (R20).
- **Equipos: computadora y tablet** (mostrador). En tablet todo se usa con el dedo: objetivos de 44 px, nada que solo
  aparezca con hover, menú lateral que se colapsa.
- **Piloto primero**: el dueño revisará capturas; si lo aprueba, la fase 2 extiende el lenguaje a las demás secciones.
  Por eso todo va en **tokens y componentes reutilizables**.

## Alcance del piloto
1. **Estructura**: `layouts/app/AppSidebarLayout.vue`, `AppSidebar.vue`, `NavMain.vue`, `NavUser.vue`,
   `AppHeader.vue`/`AppSidebarHeader.vue`, `Breadcrumbs.vue`. Menú agrupado por tarea (Vender, Catálogo, Servicio,
   Administración), sección activa clara, colapsable a íconos (y en tablet), contadores donde ya existan datos.
2. **Buscador rápido Ctrl+K / ⌘K** (y botón visible en el encabezado para tablet): ir a cualquier sección y buscar
   productos, clientes y cotizaciones usando los endpoints de búsqueda que ya existan (revisa R20); acciones rápidas
   ("Nueva cotización", "Nuevo producto", "Abrir caja"). Respeta permisos. Se carga bajo demanda.
3. **Inicio** (`pages/Dashboard.vue`): tarjetas de cifras con conteo animado, actividad reciente, accesos directos.
4. **Productos** (`admin/Products.vue`; `ProductForm.vue` solo si te sobra tiempo).
5. **Cotizaciones** (`admin/Quotes.vue` y `admin/QuoteEditor.vue`).
6. **Punto de venta** (`admin/PointOfSale.vue`): prioridad a velocidad de captura y legibilidad en tablet.

## Movimiento (obligatorio y medido)
- Transiciones entre páginas de Inertia, `<TransitionGroup>` en listas y tablas (alta, baja, reordenar), esqueletos
  al cargar, paneles laterales y diálogos con entrada suave, avisos (`sonner` ya existe), micro-interacciones en
  botones, chips y filtros, cifras que cuentan.
- Solo `transform` y `opacity`; 150–250 ms; sin animaciones en bucle salvo indicadores de carga; nada bloquea la
  interacción mientras anima. Respeta `prefers-reduced-motion`.
- Usa Vue + CSS (y GSAP, que ya está, solo donde haga falta). Sin dependencias nuevas salvo una pequeña y
  justificada en `docs/r54.md`.

## Fácil de usar
- Jerarquía clara: una acción principal por pantalla, secundarias agrupadas. Estados vacíos con la acción que toca.
- Validación en línea, confirmación en acciones destructivas, deshacer desde el aviso cuando sea posible.
- Atajos de teclado visibles en tooltips. Textos en español de México, cortos y claros.
- Revisión con `web-design-guidelines` (accesibilidad: foco visible, contraste AA en claro y oscuro, etiquetas).

## Lee primero
- `CLAUDE.md` de la raíz, `sistema/AGENTS.md`, `docs/r50.md` (tokens HUD + suave) y `docs/r20-report.md` (tema).
- Skills en `/mnt/c/Users/tit/.claude/skills/`: `taste-skill` (usa su modo para **pantallas de aplicación**:
  dashboards y admin; **sin** elegir una dirección nueva), `ui-ux-pro-max`, `awesome-design-md` (referencias de
  apps densas: Linear, Vercel, Stripe), `web-design-guidelines`; capturas con `.claude/skills/playwright-cli/` o el
  Playwright del proyecto (`tests/e2e/serve.sh` usa su propia base temporal).
- `resources/css/portal.css`, `tokens.css`, `hud-soft.css`, `app.css` y `components/ui/*` (reka-ui).

## Terminado cuando
- Componentes reutilizables (encabezado de página, tarjeta de cifra, tabla/lista con filtros y chips, estado vacío,
  panel lateral, barra de acciones masivas, etc.) y tokens del portal documentados en `docs/r54.md`, con la lista de
  secciones restantes y lo que les toca en la fase 2.
- Capturas antes/después de cada pantalla del piloto, en **claro y oscuro**, a 1440×900, 1024×768 y 820×1180, más
  una secuencia corta del buscador Ctrl+K y de una transición de lista. Índice en `/tmp/r54/README.md`.
- Sin desbordes ni texto cortado en esas resoluciones; foco visible con teclado.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` en verde (por separado) y las pruebas Playwright
  existentes del portal pasan. Reporta el tamaño del JS del portal antes y después.
- No cambia la lógica: permisos (vendedores no ven márgenes), cálculos, rutas y datos quedan igual.

## No hagas
- No toques el sitio público (`resources/views/site/**`, `layouts/site.blade.php`, CSS y JS del sitio), el armador
  ni `admin/PendingSpecs.vue` (otra ronda lo cambió).
- No escribas en la base de desarrollo ni corras migraciones o seeders sobre ella.
- No rediseñes secciones fuera del piloto (solo heredan la nueva estructura y tokens).
- Sin commits.

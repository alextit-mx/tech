# Encargo R55: todo el CRUD del portal en modales, con actualización en el lugar

## Decisión del dueño (sobre el piloto R54)
Quiere **aún más reactividad y modernidad**: una UI **moderna, vistosa y profesional**, compatible sí o sí con
**PC y tablet**. Pide:
- **Todo lo relacionado con el CRUD (crear, ver, editar, borrar) por modal en la misma pantalla.** Nada de navegar a
  otra página para dar de alta o editar.
- **Que la pantalla se actualice sola al ejecutar la acción**, según sea: la fila nueva aparece en la lista, la
  editada cambia en su lugar, la borrada sale con animación; cifras y contadores relacionados también. **Sin recargar
  la página.**
- **Un solo sistema de modal para todo el portal**: mismo aspecto, mismo comportamiento, mismas animaciones.

Mantén la dirección de R54 (marca Tech sobria, HUD + suave, claro/oscuro), pero con más vida: profundidad, luces
suaves y movimiento que se nota sin estorbar.

## Lee primero
- `docs/r54.md` (tokens y componentes del piloto) y su resultado; `CLAUDE.md`, `sistema/AGENTS.md`.
- `components/ui/dialog`, `sheet`, `sonner` (reka-ui), `lib/http.ts`, `layouts/app/AppSidebarLayout.vue`.
- Las páginas y controladores de cada sección del alcance, y sus pruebas.
- Skills en `/mnt/c/Users/tit/.claude/skills/`: `taste-skill` (modo pantallas de aplicación), `ui-ux-pro-max`,
  `web-design-guidelines`; capturas con Playwright del proyecto.

## 1. Sistema de modal único
- Un anfitrión global (`ModalHost` en el layout) y una API (`useModal()` o equivalente) para abrir cualquier
  formulario o detalle desde cualquier pantalla. Tamaños: chico (confirmar), mediano (formularios simples), grande
  (formularios con secciones o pestañas) y **pantalla completa** (editores como Cotización).
- Modales apilables (p. ej. crear un cliente desde la cotización sin perder la cotización).
- Animación de entrada desde el botón o fila que lo abrió (escala + opacidad), fondo con desenfoque. En tablet
  vertical (≤ 900 px) los medianos y grandes se abren como hoja desde abajo o a pantalla completa.
- Foco atrapado, Esc y clic fuera cierran (si hay cambios sin guardar, pregunta antes), bloqueo de scroll,
  botones de 44 px, el pie con acciones queda fijo y visible aunque el formulario sea largo.
- **URL enlazable**: abrir un modal agrega su estado a la URL (p. ej. `?editar=123`, `?nuevo=1`). Recargar o
  compartir el enlace abre la misma pantalla con el modal; Atrás lo cierra.
- Errores de validación del servidor junto a cada campo; el botón muestra estado "guardando"; atajo Ctrl+Enter
  para guardar.

## 2. Actualización en el lugar
- Al guardar: cerrar el modal, **actualizar solo lo afectado** (Inertia con `only`/`preserveState`/`preserveScroll`
  o respuestas JSON con `lib/http.ts`; elige y documenta un patrón único) y marcar la fila o tarjeta cambiada con un
  destello breve. Las listas entran y salen con `<TransitionGroup>`.
- Borrar: confirmación en modal chico, la fila sale animada y el aviso ofrece **Deshacer** donde sea seguro (si no
  lo es, solo confirmación).
- Actualización optimista solo en cambios rápidos sin riesgo (activar/desactivar, destacar, ocultar); si el
  servidor falla, se revierte y se avisa.
- Las rutas de páginas `create`/`edit` que existan siguen funcionando: redirigen a la lista con el modal abierto.

## 3. Alcance de esta ronda
Las secciones de catálogo, ventas y administración:
Productos (incluye `ProductForm` en modal grande con secciones y el cargador de fotos), Clientes, Marcas,
Categorías, Usuarios, Banners, Cotizaciones (`QuoteEditor` en pantalla completa, con alta rápida de cliente
apilada) y las acciones de Punto de venta que sean CRUD (clientes, apertura y cierre de caja).
Las demás (servicio, garantías, pólizas, equipos armados, ventas, caja, configuración, asistente, fichas) se hacen
en la siguiente ronda con este mismo sistema: déjalas listadas en `docs/r55.md` con lo que les toca.

## 4. Correcciones del piloto R54 (vistas en sus capturas)
- Menú lateral colapsado (1024×768): junto al avatar del usuario se asoma parte del nombre ("AT A"). En modo
  colapsado solo debe verse el avatar.
- Productos a 1024×768: los filtros ocupan media pantalla (el orden queda solo en un renglón y los chips en 2–3
  renglones) y la lista muestra ~3 productos. Compacta: filtros en un renglón con "Más filtros" desplegable en
  tablet, chips en una fila con desplazamiento horizontal, y en PC (≥ 1280 px) una vista de tabla más densa.

## Terminado cuando
- En las secciones del alcance no queda ningún alta/edición/borrado que navegue a otra página ni recargue toda la
  pantalla (compruébalo con Playwright: crear, editar y borrar en cada sección sin cambio de página completa).
- Pruebas de Playwright nuevas para el sistema de modal: abrir, validar con error del servidor, guardar y ver la
  fila actualizada, borrar y deshacer, URL enlazable, cambios sin guardar, apilado. En 1440×900 y 1024×768, y una
  pasada en 820×1180.
- Capturas en claro y oscuro de cada modal en PC y tablet, más secuencias cortas de abrir/guardar/borrar. Índice
  en `/tmp/r55/README.md`.
- Permisos intactos (vendedores no ven márgenes ni administran usuarios, etc.); pruebas PHP existentes pasan.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` en verde (por separado). Reporta el tamaño del JS
  del portal antes y después.
- `docs/r55.md`: el patrón (cómo abrir un modal, cómo actualizar en el lugar) para que la siguiente ronda lo copie.

## No hagas
- No toques el sitio público ni el armador.
- No escribas en la base de desarrollo ni corras migraciones o seeders sobre ella.
- No cambies reglas de negocio, cálculos ni permisos.
- Sin commits.

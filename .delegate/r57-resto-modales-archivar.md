# Encargo R57: el resto del portal en modales + Archivar/Eliminar

## Contexto
R55 creó el sistema de modal único con actualización en el lugar (`docs/r55.md`) para Productos, Clientes, Marcas,
Categorías, Usuarios, Banners, Cotizaciones y Punto de venta. R56 agregó avisos con sonido e indicador de conexión
(`docs/r56.md`). Esta ronda **copia el mismo patrón** al resto y agrega la regla de borrado que eligió el dueño.

## Lee primero
- `docs/r54.md`, `docs/r55.md` (lista de secciones pendientes y el patrón), `docs/r56.md`, `sistema/AGENTS.md`.
- Páginas, controladores, requests, políticas y pruebas de cada sección del alcance.

## 1. Secciones restantes en modal
Servicio técnico (`ServiceOrders.vue`, `ServiceOrder.vue`), Garantías (`Warranties.vue`, `WarrantyForm.vue`),
Pólizas (`ServicePlans.vue`), Equipos armados (`Builds.vue`, `BuildForm.vue`), Ventas (`Sales.vue`, `Sale.vue`),
Caja (`Cash.vue`), Configuración (`Settings.vue`), Asistente IA (`AssistantConversations.vue`), Fichas pendientes
(`PendingSpecs.vue`) y Consulta sin internet (`OfflineInquiry.vue`).
- Mismo diseño de R54 (encabezado, filtros compactos, chips en una fila, tabla densa ≥ 1280 px, tarjetas en tablet)
  y mismo sistema de modal de R55: altas, ediciones, detalles y acciones sin cambiar de página, con actualización en
  el lugar y los avisos de R56.
- Editores grandes (orden de servicio, equipo armado) a pantalla completa; detalles de venta en modal grande.
- Las rutas de páginas que existan siguen funcionando: abren la lista con el modal correspondiente.

## 2. Archivar / Eliminar (decisión del dueño)
Aplica a Productos, Clientes, Marcas, Categorías, Usuarios, Cotizaciones y Equipos armados.
- **Si el registro ya se usó** (ventas, cotizaciones, órdenes, garantías, equipos armados, historial): **se archiva**.
  Desaparece de listas, buscadores, tienda, punto de venta y configurador; se ve con el filtro "Archivados" y se
  puede **restaurar**.
- **Si nunca se usó: se elimina de verdad.** Para permitir Deshacer, primero queda marcado como eliminado (oculto en
  todo, incluido Archivados) y una tarea programada diaria lo borra definitivamente (con sus fotos) después de 7 días.
- El modal de confirmación dice cuál de los dos pasará y por qué ("Tiene 3 ventas: se archivará"). El aviso ofrece
  **Deshacer** en ambos casos.
- Reglas: no se puede archivar ni eliminar "Público en general", al propio usuario ni al último dueño activo. Marca o
  categoría con productos activos: no se archiva; el aviso dice cuántos productos tiene y enlaza a ellos. Cotización
  aceptada o convertida en venta: solo se archiva. Un usuario archivado no puede iniciar sesión (se cierran sus
  sesiones, como con los inactivos).
- La importación mensual de precios (`productos:importar`) **no** revive productos archivados: los cuenta y los
  reporta aparte.
- Solo el **dueño** archiva, elimina y restaura (los vendedores no ven esas acciones). Respeta el sistema de
  permisos existente.
- Migraciones nuevas (columnas de archivado/eliminado): **créalas pero no las corras** en la base de desarrollo; yo
  las corro. Las pruebas usan SQLite en memoria.

## Terminado cuando
- En todo el portal no queda alta, edición, borrado ni acción que navegue a otra página o recargue la pantalla
  completa (Playwright por sección, en 1440×900 y 1024×768, y una pasada en 820×1180).
- Pruebas PHP de archivar/eliminar/restaurar/purgar por tipo, reglas de bloqueo, permisos (vendedor recibe 403),
  efecto en tienda, punto de venta, configurador e importación.
- Capturas en claro y oscuro de cada sección y sus modales en PC y tablet. Índice en `/tmp/r57/README.md`.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` en verde (por separado); Playwright del portal y del
  punto de venta sin conexión pasan. Tamaño del JS antes y después.
- `docs/r57.md` con el inventario y los pasos de despliegue (migraciones y la tarea programada nueva).

## No hagas
- No toques el sitio público ni el armador, salvo ocultar archivados/eliminados en sus consultas.
- No cambies cálculos, folios ni la sincronización sin conexión.
- No escribas en la base de desarrollo ni corras migraciones o seeders sobre ella.
- Sin commits.

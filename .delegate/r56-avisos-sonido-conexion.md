# Encargo R56: avisos tipo SweetAlert con sonido + indicador de conexión sutil en la barra superior

## Decisión del dueño
- Quiere **notificaciones tipo SweetAlert, con sonido**, sobre todo para el **punto de venta**.
- El estado sin internet hoy es una franja grande en el punto de venta ("Caja abierta · Sin agente… · Sin internet:
  listo · copia del…"). Lo quiere **mucho más sutil, arriba en la barra superior**, en todo el portal: algo discreto
  cuando hay internet y visible cuando no.
- Siguiente ronda (no la hagas ahora): clientes, órdenes de servicio y productos también se podrán registrar sin
  internet. Deja el indicador preparado para contar pendientes de varios tipos, no solo ventas.

## Lee primero
- `docs/r54.md`, `docs/r55.md` (sistema de modal único: los avisos se construyen **encima** de él), `docs/pos.md`,
  `docs/r43.md`, `docs/r43b.md`.
- `resources/js/pages/admin/PointOfSale.vue`, `composables/useOfflinePos.ts`, `resources/js/pos/*`,
  `composables/useTicketPrinting.ts`, `components/AppSidebarHeader.vue`, `components/ui/sonner`,
  `resources/js/builder/sfx.ts` (ejemplo de sonidos con WebAudio).

## 1. Sistema de avisos (uno solo para todo el portal)
- **Alerta central** (estilo SweetAlert) para lo importante, hecha **sobre el modal de R55**, sin agregar
  SweetAlert2: ícono animado en SVG (palomita que se dibuja, tache con sacudida, advertencia que late, reloj o nube
  para "sin internet"), título, texto, hasta 3 botones, cierre automático opcional con barra de tiempo. Teclado:
  Enter confirma, Esc cierra.
- **Avisos pequeños** (los toasts de `sonner`) para lo menor, con el mismo estilo y colores.
- Una API: `notify.success/error/warning/info(...)` para avisos pequeños y `alert.success/error/warning/confirm(...)`
  para la alerta central (o nombres equivalentes). Reemplaza los `alert()`/`confirm()` nativos y los avisos sueltos
  que encuentres en el portal.

## 2. Sonidos
- Sintetizados con WebAudio (sin archivos, o archivos de < 5 KB cada uno), cortos y agradables, a volumen bajo:
  escaneo agregado (bip), código no encontrado (zumbido grave), existencias insuficientes, **cobro exitoso** (tipo caja
  registradora, < 800 ms), error, advertencia, se fue el internet, volvió el internet, pendientes subidos, aviso nuevo.
- Preferencia por usuario en este navegador: sonido sí/no y volumen, en el menú del usuario y con un botón rápido
  en el punto de venta. Activado por omisión. El audio se habilita con la primera interacción (regla de los
  navegadores). Con "reducir movimiento" los íconos no animan, pero el sonido sigue según la preferencia.

## 3. Punto de venta
- Cobro exitoso: alerta central con palomita, total y **cambio en grande**, botones "Nueva venta" (Enter) y
  "Reimprimir ticket". Cierre automático en 4 s si no hay cambio que entregar.
- Escaneo: bip y destello en la partida agregada; no encontrado: zumbido y aviso pequeño con el código.
- Existencias insuficientes, error de cobro, error del agente de impresión, venta guardada sin internet (con su
  folio `SC-…`) y "N ventas subidas": aviso con su sonido.
- Quita la franja grande de estado. "Caja abierta" queda compacta en el encabezado del punto de venta; impresora y
  sin internet pasan al indicador de la barra superior.

## 4. Indicador de conexión en la barra superior (todo el portal)
- En `AppSidebarHeader`: con internet, **solo un punto verde pequeño** (tooltip "En línea"). Sin internet: una
  pastilla ámbar "Sin internet · N por subir". Subiendo: "Subiendo N…" con indicador. Al volver: "De nuevo en
  línea" por 3 s y regresa al punto.
- Clic o toque: panel con el detalle (estado de la conexión, copia para trabajar sin internet con su fecha, agente
  de impresión, pendientes por tipo y botón "Subir ahora").
- Detección confiable: `navigator.onLine` + una consulta ligera al servidor cada 30 s solo con la pestaña visible y
  después de cualquier error de red. Sin internet no debe lanzar errores en consola en bucle.

## 5. Avisos nuevos en vivo
- Cotizaciones nuevas desde la tienda o el configurador: consulta ligera cada 60 s (pestaña visible, sesión
  iniciada) y aviso pequeño con sonido "aviso nuevo" y enlace para abrirla; el contador del menú se actualiza solo.

## Terminado cuando
- Pruebas JS: cola de avisos, preferencia de sonido guardada, detección de conexión (con red simulada).
- Playwright: cobro exitoso muestra la alerta con el cambio; código no encontrado; cortar la red
  (`context.setOffline`) cambia el indicador a "Sin internet", guardar una venta lo cuenta, volver la red la sube y
  muestra el aviso; preferencias de sonido.
- Capturas en claro y oscuro, en PC y tablet: alerta de cobro, error, indicador en sus estados y su panel.
  Índice en `/tmp/r56/README.md`.
- `bash .delegate/verify.sh types`, `check`, `test` y `build` en verde (por separado); las pruebas de Playwright del
  portal y del punto de venta sin conexión siguen pasando. Reporta el tamaño del JS antes y después.
- `docs/r56.md` con la API de avisos y sonidos.

## No hagas
- No cambies la lógica de ventas, sincronización ni folios (solo cómo se avisan).
- No toques el sitio público ni el armador.
- No escribas en la base de desarrollo ni corras migraciones o seeders sobre ella.
- Sin commits.

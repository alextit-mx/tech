# Punto de venta, tickets y facturación (especificación)

Decisiones del dueño (2026-11-07):

- ticket térmico **configurable** de 80 o 58 mm, con 80 por defecto;
- la venta **descuenta existencias** y cancelarla las regresa;
- **apertura y corte de caja** por vendedor;
- el portal sigue en Vue + Inertia; el sitio público sigue en Blade, con Vue solo por partes;
- la facturación se **prepara** ahora y se timbra en una fase posterior. Tendrá dos caminos: la emite el vendedor al
  momento o la genera el cliente desde el QR del ticket.

Se implementa en tres fases: **F1** ventas y caja, **F2** ticket, QR y página pública, **F3** facturación preparada.

## Reglas generales

- **Montos:** los precios del catálogo incluyen IVA (16 %). La venta guarda los importes con IVA. Por partida:
  `base = round(total / 1.16, 2)` y `iva = total − base`. Los totales de la venta suman partidas, sin recalcular sobre
  el total, para que coincidan con un CFDI.
- **Folios:** `Folio::next('VTA')` da `VTA-AAAA-NNNN`.
- **Cliente por defecto:** "Público en general", el de `clientes:publico-general`. Si no existe, se crea con la misma
  lógica.
- **Permisos:**
    - dueño y vendedor venden y manejan su propia caja;
    - solo el dueño cancela ventas, ve las cajas de todos y cambia los ajustes del ticket.
    - Respeta las políticas o el middleware de roles que ya existen.
- **Diseño del portal:** usa sus componentes y su tema claro/oscuro, sin estilos nuevos sueltos. Es una pantalla de
  trabajo de mostrador: densa, rápida y operable con teclado. Las skills de diseño aplican como en el resto del
  portal (`CLAUDE.md`).

## F1 · Ventas y caja

### Datos

- **`sales`:**
    - `folio`, `customer_id`, `user_id`, `quote_id` (null), `cash_session_id`;
    - `status`: `completed` o `cancelled`;
    - `subtotal`, `tax`, `discount`, `total`;
    - `public_token`: único, 40 caracteres aleatorios;
    - `notes`;
    - `cancelled_at`, `cancelled_by`, `cancel_reason`;
    - `invoice_status`: `none`, `requested`, `invoiced` o `global`, por defecto `none`;
    - timestamps.
- **`sale_items`:**
    - `sale_id`, `product_id` (null si es partida libre);
    - `sku`, `brand`, `model`, `description`, guardados como copia al momento de vender;
    - `quantity`, `list_price` (precio del catálogo), `unit_price` (precio cobrado con IVA), `total`, `base`, `tax`;
    - `warranty` (texto, como en la cotización), `serials` (lista, opcional);
    - `stock_taken` y `stock_24h_taken`, para regresar exacto al cancelar;
    - `sat_product_key` y `sat_unit_key` (null hasta F3).
- **`sale_payments`:**
    - `sale_id`;
    - `method`: `cash`, `debit`, `credit`, `transfer` u `other`, con su clave SAT de forma de pago en
      `App\Support\Sat`: 01, 28, 04, 03 y 99;
    - `amount` (lo que se aplica a la venta), `received` y `change` (solo efectivo), `reference` (opcional).
- **`cash_sessions`:**
    - `user_id`, `opened_at`, `opening_amount`;
    - `closed_at`, `counted_amount`, `expected_amount`, `difference`, `notes`.
    - Una sola caja abierta por usuario.
- **`cash_movements`:**
    - `cash_session_id`, `user_id`;
    - `type`: `in`, `out` o `refund`;
    - `amount`, `reason`, `sale_id` (null).
- **Garantías:** agrega `sale_id` (null) a `warranties`.

### Flujo

- **Pantalla `/admin/punto-de-venta`** (Inertia + Vue):
    - Si no hay caja abierta, primero pide el fondo inicial.
    - **Buscador:** reutiliza `ProductSearch`. Un código exacto de SKU o GTIN más Enter agrega la pieza directo, para
      los lectores de código de barras.
    - **Carrito:** cantidad, precio editable (se conserva `list_price` para mostrar el descuento), partida libre, series
      opcionales por pieza y garantía tomada del producto.
    - **Cliente:** "Público en general" por defecto, con búsqueda y alta rápida (reutiliza `CustomerDialog`).
    - **Pagos:** uno o varios métodos. En efectivo calcula el cambio. No se puede cobrar si lo pagado no cubre el total.
    - **Existencias:** avisa si la cantidad supera `stock + stock_24h`, pero permite vender.
    - **Atajos de teclado:** buscar, cobrar y nueva venta.
- **Al cobrar**, en una transacción:
    - crea la venta, las partidas y los pagos;
    - descuenta primero de `stock` y después de `stock_24h`, sin bajar de 0, y guarda cuánto tomó de cada uno;
    - crea la garantía con sus partidas (reutiliza `Warranty`/`WarrantyItem` y sus reglas), con las series;
    - al terminar, muestra el folio con los botones "Imprimir ticket" (F2) y "Nueva venta".
- **Cotización → venta:**
    - En la cotización, el botón "Convertir en venta" abre el punto de venta con su cliente, partidas y precios.
    - Si la cotización está vencida, avisa y ofrece actualizar a precios del día.
    - Al cobrar, la venta guarda `quote_id` y la cotización pasa a `accepted`. En el listado y en el detalle muestra
      "Vendida · VTA-…".
    - Una cotización ya vendida avisa antes de venderse otra vez.
- **Ventas `/admin/ventas`:**
    - listado con filtros (fechas, vendedor, estado, forma de pago, búsqueda por folio, cliente o serie) y totales por
      forma de pago del filtro;
    - **detalle:** partidas, pagos, garantía, cotización de origen, reimprimir y cancelar.
- **Cancelar** (solo el dueño):
    - pide un motivo;
    - regresa las existencias exactas y anula la garantía con el mecanismo de `Warranty`;
    - si hubo efectivo, registra un `refund` en la caja abierta de quien cancela, y exige tener caja abierta;
    - no se puede cancelar una venta con `invoice_status = invoiced` (en F3 eso requerirá cancelar el CFDI).
- **Caja `/admin/caja`:**
    - caja abierta: fondo, ventas por forma de pago, entradas y salidas con motivo;
    - **corte:** se captura el efectivo contado y el sistema compara contra lo esperado. Esperado = fondo + efectivo
      neto de ventas + entradas − salidas − reembolsos.
    - El dueño ve el historial de cortes de todos; el vendedor, los suyos.
- **Tablero:** ventas del día y total cobrado, junto a lo que ya muestra.
- **Menú del portal:** "Punto de venta", "Ventas" y "Caja".

## F2 · Ticket, QR y página pública

- **Ticket:** página HTML para impresión del navegador.
    - Rutas: `/admin/ventas/{venta}/ticket` y una para el corte de caja.
    - `@page` con el ancho del ajuste `ticket_width` (80 o 58 mm) y margen 0.
    - Contenido:
        - logo en blanco y negro;
        - datos del negocio (nombre, razón social, RFC, dirección, teléfono);
        - folio, fecha, vendedor y cliente;
        - partidas con garantía y series;
        - subtotal, IVA y total;
        - pagos y cambio;
        - **QR** a `/venta/{public_token}`, con el texto "Consulta tu compra y garantía en línea";
        - pie configurable (`ticket_footer`).
    - Se imprime desde un iframe oculto, sin salir del punto de venta. Con el ajuste `ticket_auto_print`, se imprime
      solo al cobrar.
    - Documenta cómo usar Chrome o Edge con `--kiosk-printing` para imprimir sin diálogo.
- **Logo del ticket:** nuevo tipo `logo_ticket` en Ajustes → Logotipos. Si no hay, usa el del PDF con filtro de
  escala de grises y contraste.
- **QR:** se genera en el servidor como SVG, con una librería PHP pura (sin extensiones que el hosting compartido no
  tenga).
- **Página pública `/venta/{token}`** (Blade, identidad gamer HUD):
    - muestra folio, fecha, partidas, total y la garantía de cada pieza con su estado y fecha de vencimiento;
    - el cliente aparece solo con iniciales;
    - liga a `/garantia`;
    - en F3 tendrá el botón "Facturar mi compra";
    - `noindex`, y un token inválido da 404.
- **Ajustes:** `ticket_width`, `ticket_footer` y `ticket_auto_print`.

## F3 · Facturación preparada (sin timbrar todavía)

- **Claves SAT:**
    - `sat_product_key` (ClaveProdServ) y `sat_unit_key` (ClaveUnidad, por defecto H87) en las categorías, con valor
      propio opcional en cada producto;
    - se editan en el portal;
    - un aviso lista las categorías sin clave;
    - la venta copia las claves a sus partidas.
- **Ajustes fiscales del emisor:** régimen, CP del lugar de expedición, serie y plazo de autofactura (por defecto,
  hasta el último día del mes de la compra). Las credenciales del proveedor de timbrado (PAC) van **solo en `.env`**.
- **`invoices`:**
    - `sale_id`;
    - copia de los datos del receptor: RFC, nombre, régimen, CP, uso CFDI, correo;
    - `payment_form` (clave SAT de la forma de pago principal) y `payment_method` (PUE);
    - `status`: `requested`, `stamped`, `failed` o `cancelled`;
    - `requested_by`: `staff` o `customer`;
    - `uuid`, `series`, `folio`, `xml_path`, `pdf_path`, `error`, `provider` y fechas.
- **Interfaz `InvoiceProvider`:** con `NullInvoiceProvider` por defecto (`config/invoicing.php`, driver por `.env`),
  que deja la factura en `requested`, "pendiente de timbrar". El timbrado real será otro driver en la fase siguiente.
- **Camino 1, el vendedor:**
    - en el detalle de la venta, "Facturar" usa los datos de un cliente registrado o los captura;
    - valida con `Sat` el RFC, el régimen según tipo de persona y el uso CFDI compatible con el régimen;
    - crea la solicitud.
- **Camino 2, el cliente:** en `/venta/{token}/facturar` captura RFC, razón social, régimen, CP, uso CFDI y correo.
    - Mismas validaciones.
    - Solo dentro del plazo; fuera de él, aparece "Comunícate con la tienda".
    - Con límite de intentos y un campo trampa contra bots.
    - Una venta solo admite una solicitud activa.
- **Portal `/admin/facturas`:** solicitudes por estado. El tablero avisa de las pendientes.
- **Factura global:** reporte mensual de las ventas sin factura, para la futura factura global de público en general.
  Solo el reporte.

## Configurar la impresora térmica en Windows

1. Instala el controlador del fabricante para tu modelo y conecta la impresora. Desde **Configuración → Bluetooth y dispositivos → Impresoras y escáneres**, imprime una página de prueba.
2. En **Preferencias de impresión** del controlador, selecciona el papel de **80 mm** o **58 mm**, según el rollo. En el portal, entra como dueño a **Configuración → Ticket** y elige ese mismo ancho. El ticket ajusta el largo de la página a su contenido.
3. En la primera impresión desde Chrome o Edge, elige esa impresora, el mismo tamaño de papel, escala **100 %**, **Márgenes: Ninguno** y desactiva **Encabezados y pies de página**. Guarda estas preferencias. El ticket de 58 mm coloca la descripción y los importes en líneas separadas.
4. En Windows, desactiva **Permitir que Windows administre mi impresora predeterminada** y establece la térmica como **Predeterminada**. Esta será la impresora que use el modo sin diálogo.
5. Crea un acceso directo de Chrome o Edge para el mostrador. En **Propiedades → Destino**, conserva la ruta del navegador entre comillas y agrega `--kiosk-printing`, seguido de la dirección del portal. Ejemplos (ajusta la ruta instalada y el dominio):

    ```text
    "C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing "https://tu-dominio.mx/admin/punto-de-venta"
    "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk-printing "https://tu-dominio.mx/admin/punto-de-venta"
    ```

6. Cierra todas las ventanas del navegador y ábrelo con ese acceso directo para que aplique la opción. **Imprimir ticket** y **Imprimir corte** imprimen desde un iframe oculto; con `--kiosk-printing` se usa la impresora predeterminada sin diálogo. Sin esa opción se abre el diálogo normal.
7. Activa **Imprimir automáticamente al cobrar** en **Configuración → Ticket** si quieres imprimir después de cada cobro. Consultar o recargar una venta no dispara otra impresión. Haz una venta de prueba en tu entorno de pruebas y revisa que se lean los importes y el QR. Si cambias de rollo, actualiza tanto el controlador como el ajuste del portal.

El logo del ticket se configura en **Configuración → Logotipos**. Se recomienda PNG en blanco y negro, de unos 400 px de ancho. Si no subes uno, se usa el logo de PDF con escala de grises y alto contraste.

## Agente de impresión

El agente de Windows imprime directamente en la térmica ESC/POS, sin diálogo, y abre el cajón conectado a la impresora cuando el cobro incluye efectivo. La impresión del navegador queda como respaldo.

1. En el portal, como dueño, abre **Configuración → Ticket → Descargar agente de impresión (Windows)**. Guarda `TechComputerImpresion.exe` en una carpeta fija, por ejemplo `Documentos\TechComputer`; después ejecútalo. No necesita permisos de administrador.
2. El programa no está firmado. Si SmartScreen lo detiene, elige **Más información → Ejecutar de todas formas**.
3. La primera vez se abre la configuración. También puedes abrirla desde el ícono rojo de impresora junto al reloj, opción **Configurar**, o en `http://127.0.0.1:17891/`.
4. Elige la impresora instalada y el papel de **58 u 80 mm**. Para una impresora de red, elige **Impresora de red**, su IP y el puerto **9100**. Guarda la configuración. Para USB usa el controlador del fabricante; no necesitas compartir la impresora.
5. Pulsa **Imprimir prueba**. Compara las muestras `ñ á é í ó ú ü ¿ ¡ $` de **1252, 850 y 858**. En el portal, **Configuración → Ticket → Página de códigos**, selecciona la que se lea bien y guarda. Si ninguna muestra se lee correctamente, revisa la tabla ESC/POS del modelo: algunos fabricantes usan números distintos.
6. Pulsa **Abrir cajón** en la configuración. Si no responde, verifica que esté conectado a la impresora y prueba **Pin 5** en lugar de **Pin 2**; guarda antes de probar.
7. Marca **Iniciar con Windows** y guarda. Conserva el ejecutable en esa carpeta para que Windows pueda encontrarlo al iniciar sesión.
8. Abre el punto de venta. Cuando Chrome o Edge pregunte si permites acceder a **dispositivos de la red local**, elige **Permitir**. El indicador debe mostrar **Impresora lista: [nombre] · [ancho] mm**. Si cambias la configuración, vuelve a la ventana del portal para actualizar el indicador.
9. Activa **Imprimir automáticamente al cobrar**. **Abrir cajón al cobrar en efectivo** viene activado por defecto y también aplica a pagos mixtos que tengan efectivo. Las reimpresiones y los cortes no abren el cajón. El botón **Abrir cajón** del punto de venta aparece con caja abierta e impresora lista; registra **Apertura manual**, por $0.00, en la caja del vendedor y no altera el corte.

Si el agente está cerrado, no tiene impresora lista o falla el envío, se avisa y se usa la impresión del navegador con las preferencias de R28. Ese respaldo no envía un pulso al cajón. Si Windows aceptó un trabajo antes de perderse la respuesta, comprueba la cola antes de reimprimir para evitar duplicados. “Ticket impreso” confirma que el agente aceptó el envío; el papel y el estado físico dependen de la impresora y su controlador.

### Si la prueba imprime pero el portal abre el diálogo

Abre `http://127.0.0.1:17891/status` en el mismo navegador que usas para el portal y revisa `ready`. Desde la versión **1.0.1**, una impresora local está lista si está configurada y Windows permite abrirla; las advertencias del controlador aparecen en `detail` y no bloquean la impresión. Si `ready` es `false`, revisa la impresora seleccionada y su conexión (para red, también la IP y el puerto).

Elige el ancho correcto del rollo en la configuración del agente: **58 mm** para una POS58 de ese ancho, u **80 mm** para un rollo de 80 mm. Un ancho mayor al papel puede cortar el ticket.

Descarga el agente **1.0.1** desde **Configuración → Ticket**. Cierra el anterior con **Salir** desde el ícono junto al reloj, sustituye `TechComputerImpresion.exe` por el descargado y ábrelo de nuevo. Revisa `/status` para confirmar la versión y vuelve al portal para actualizar el indicador.

El agente solo escucha en `127.0.0.1:17891`. Guarda los ajustes en `%APPDATA%\TechComputerImpresion\config.json`. Los orígenes predeterminados son `https://techcomputer.com.mx`, `https://www.techcomputer.com.mx` y `http://localhost:8000`. Para otro dominio o puerto agrégalo en **Orígenes permitidos**, uno por línea y sin diagonal final. **Salir** en el menú del ícono cierra el agente. Si ejecutas el programa dos veces, se abre la configuración del que ya está en ejecución.

Para desarrollo: `bash herramientas/impresion/test.sh` corre las pruebas Go en Linux con Docker. `bash herramientas/impresion/build.sh` compila con la imagen oficial `golang:1.27.3` para Windows amd64 y deja el ejecutable y sus licencias en `sistema/public/descargas/`. El ícono se genera desde código; `.exe`, `.ico` y `.syso` se excluyen de Git. `bash herramientas/empaquetar.sh --solo-app` recompila e incluye el agente y sus licencias en el ZIP.

## Modo sin conexión

Si se cae el internet con el punto de venta abierto y tu caja ya estaba abierta, puedes seguir buscando en el catálogo guardado, cobrar con cualquier forma de pago, imprimir mediante el agente de Windows y abrir el cajón. Para tarjeta, **cobra con la terminal antes de registrar**. El cliente será siempre **Público en general**: escribe su nombre y teléfono en la nota si los necesitas.

Al cobrar, confirma **“Sin conexión. ¿Guardar la venta en esta computadora e imprimir ticket provisional?”**. Espera a ver **Venta guardada** y su folio `SC-AAMMDD-XXXXXX`; después inicia una nueva venta. El ticket muestra ese provisional. Su QR mostrará la compra, folio final `VTA-…` y garantía cuando se suba. Si no está disponible el agente, anota el provisional: sin internet ni agente no se puede imprimir. Reimprimir un ticket provisional no vuelve a abrir el cajón.

El aviso fijo indica cuántas ventas están guardadas en esa computadora, si están **Subiendo…** o si alguna tiene error. Se suben solas cuando vuelve la conexión; también puedes pulsar **Subir ahora**. Espera a que no queden pendientes antes de hacer el corte. Si los hay, se muestra **“Sube las N ventas pendientes antes del corte”**. Los errores se conservan y muestran su motivo; comunícate con el dueño si no se resuelven al reintentar. Si tu caja ya fue cerrada desde otro lugar, al subir se usará tu caja abierta actual; si no tienes, se dejarán en la caja original con una nota para revisar el corte.

Si aparece **“Inicia sesión para subir N ventas pendientes”**, vuelve a iniciar sesión con el mismo usuario, en el mismo navegador y perfil de esa computadora, y abre el punto de venta con internet. La bandeja se conserva y podrá reintentar. El dueño puede subir ventas de otro vendedor si recibe los datos; no se mezclan las bandejas de los usuarios.

Sin conexión no puedes abrir caja, hacer corte, cancelar, facturar, convertir cotizaciones ni dar de alta clientes. Para consultar ventas recientes, usa **Consulta sin internet**; si tienes ventas pendientes sin subir, permanece en el punto de venta hasta sincronizarlas. Si se reinicia la PC o se recarga sin internet, abre el punto de venta como siempre; carga la última versión guardada. Requisito: haber abierto el portal con internet en esa computadora al menos una vez después de cada actualización del sistema. No borres los datos del navegador ni cambies de perfil mientras haya pendientes. La bandeja vive en esa computadora y ese perfil; no aparece automáticamente en otra PC. Procura subir las ventas el mismo día: el servidor acepta hasta siete días de antigüedad y revisa que el reloj no esté más de cinco minutos adelantado.

Al abrir desde la copia guardada se muestra **“Abierto sin internet con la información guardada el {fecha de la instantánea}”**. Necesitas Chrome o Edge con almacenamiento habilitado y el sitio en HTTPS (localhost también permite las pruebas). Si no hay copia, se pide abrir una vez con internet. Cerrar sesión borra la copia de la página y sus recursos; conserva el catálogo del punto de venta y las ventas pendientes en IndexedDB. Después de cerrar sesión, vuelve a abrir el punto de venta con internet para preparar otra copia.

Junto al indicador de la impresora aparece el estado de preparación de esa computadora:

- **Sin internet: preparando…**: espera mientras se registra el service worker y se guardan la página y sus recursos.
- **Sin internet: listo · copia del dd/mm hh:mm**: el worker confirmó la preparación y el navegador comprobó la copia de la página en Cache API y la instantánea del catálogo en IndexedDB. La fecha corresponde a la copia de la página; espera este estado antes de probar sin red.
- **Sin internet: no disponible · motivo**: no se confirmó la preparación. El motivo identifica falta de soporte, conexión no segura, registro rechazado, almacenamiento bloqueado, recurso que no se pudo guardar o preparación sin respuesta en 20 segundos. Abre con internet y revisa el motivo; en la consola del navegador los detalles llevan el prefijo `[POS sin internet]`.

Si dice **no disponible**, usa Chrome o Edge actualizado, el sitio en HTTPS y una ventana normal: **no uses incógnito**. Habilita el almacenamiento del sitio. En Chrome, no tengas activado **“Borrar cookies y datos de sitios al cerrar todas las ventanas”**, o agrega `techcomputer.com.mx` a **“Sitios que siempre pueden usar cookies”**. Si falló un recurso, revisa la URL indicada y vuelve a abrir con internet. **No recargues con Ctrl+Shift+R sin internet**: esa recarga puede omitir la copia guardada. El sistema solicita almacenamiento persistente cuando el navegador lo permite; que Chrome lo rechace no impide preparar la copia ni garantiza que los datos se conserven si se borran manualmente.

## Consulta sin internet

El menú **Consulta sin internet** del **Panel de control** muestra los productos y sus precios con IVA, existencias locales y de 24 horas, garantía y publicación; clientes con teléfono, correo y RFC; cotizaciones de los últimos 90 días y ventas de los últimos 30 días, con partidas y formas de pago. Respeta el acceso del personal en línea. No guarda costos, márgenes ni proveedores para ningún rol. La pantalla solo permite buscar y consultar, sin editar con o sin conexión.

Abre cualquier página del portal con internet en esa computadora para preparar la copia. Se actualiza en segundo plano si tiene 15 minutos o más y se revisa cada 15 minutos mientras el portal está abierto. **Datos guardados el dd/mm hh:mm** indica la antigüedad real; sin internet los precios, existencias y estados pueden estar desactualizados. Si falla la navegación del portal por falta de red, se abre la consulta local; el punto de venta mantiene su propia página y bandeja.

Al cerrar sesión se borran los datos de consulta del usuario y las copias de páginas y recursos. **Las ventas pendientes del punto de venta se conservan**. Para volver a preparar la consulta hay que iniciar sesión y abrir el portal con internet. El almacenamiento es por usuario, computadora y perfil del navegador. Más detalles y verificación en `docs/r44.md`.

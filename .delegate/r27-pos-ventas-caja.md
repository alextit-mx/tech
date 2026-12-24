# Encargo R27: punto de venta, fase F1 (ventas y caja)

## Lee primero
- `sistema/docs/pos.md`: la especificación completa. Este encargo es **solo la sección F1** y sus "Reglas
  generales". No hagas F2 ni F3, pero deja los campos que la especificación ya pide para ellas (`public_token`,
  `invoice_status`, `sat_*` en las partidas).
- `sistema/AGENTS.md` y `sistema/docs/plan.md`: reglas del código y del portal.
- Lo que se reutiliza:
  - cotizaciones: `Quote`, `QuoteService`, `QuoteController` y el editor de cotización en Vue (su buscador usa
    `ProductSearch`);
  - clientes: `CustomerDialog` y `CustomerFields`;
  - garantías: `Warranty`, `WarrantyItem` y `WarrantyController`;
  - folios: `Folio`;
  - catálogo SAT: `Sat`;
  - el comando `clientes:publico-general`.

## Cambios
1. **Migraciones nuevas** para `sales`, `sale_items`, `sale_payments`, `cash_sessions` y `cash_movements`, y la
   columna `warranties.sale_id`. Deben funcionar en SQLite y en MySQL. **Corre la migración en local**: solo agrega
   tablas y una columna nullable, sin borrar datos.
2. Modelos, servicio de venta (`SaleService`, todo en una transacción), controladores y peticiones validadas para
   **todo F1** de la especificación:
   - las pantallas de punto de venta, ventas y caja;
   - la conversión de cotización a venta;
   - la cancelación;
   - las existencias y la garantía automática;
   - el tablero y el menú.
3. Los textos de la interfaz, en español de México.
4. **Pruebas (Feature):**
   - venta con pagos mixtos y cambio;
   - descuento de existencias de `stock` y luego de `stock_24h`;
   - la cancelación regresa las existencias exactas, anula la garantía y registra el reembolso en caja;
   - el vendedor no puede cancelar;
   - sin caja abierta no se vende;
   - el corte calcula lo esperado y la diferencia;
   - cotización a venta (precios, aviso si está vencida y aviso si ya está vendida);
   - el lector de código agrega por SKU exacto;
   - la venta crea la garantía con las series;
   - "Público en general" por defecto.
5. **Capturas** con `playwright-cli` a 1440 y a 390 de ancho, en claro y en oscuro:
   - el punto de venta con carrito y pagos;
   - el detalle de una venta;
   - la caja y su corte.
   - Usa datos de prueba en una base temporal, no en `database/database.sqlite`. Guárdalas en `/tmp` y reporta sus
     rutas.
6. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- **No borres ni modifiques datos de la base de desarrollo.** Solo la migración nueva. Sin `migrate:fresh`, sin
  `verify.sh migrate` ni `all`, y sin comandos `catalogo:*` o `equipos:*`.
- No cambies el sitio público.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos creados y cambiados, las rutas de las capturas, el nombre del zip y cualquier decisión que
  hayas tenido que tomar fuera de la especificación.

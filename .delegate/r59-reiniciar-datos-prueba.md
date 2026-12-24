# Encargo R59: comando para reiniciar los datos de prueba antes de producción

## Objetivo
El dueño usó el hosting para pruebas y ahora entra en producción. Hace falta un comando de Artisan que borre todos los
datos comerciales de prueba, regrese al inventario lo que descontaron las ventas y reinicie los folios, sin tocar el
catálogo, usuarios, ajustes, banners ni armados (builds). Se correrá en el hosting (MySQL, PHP 8.3, sin SSH: cPanel
Terminal), así que debe ser un solo archivo nuevo, autosuficiente, que funcione con el esquema actual.

## Lee primero
- `sistema/app/Console/Commands/DeleteTestQuotes.php`: patrón a seguir (tabla de conteos, `--simular`, `--force`,
  confirmación, revisión de llaves foráneas con `Schema::getForeignKeys`, transacción).
- `sistema/app/Services/SaleService.php`: cómo se descuenta `stock`/`stock_24h` (`stock_taken`, `stock_24h_taken`) y
  cómo la cancelación los regresa (cerca de la línea 177) y qué valor de `status` tiene una venta cancelada.
- `sistema/app/Support/Folio.php`: llaves de `sequences` (`COT-2026`, `VTA-…`, `OS-…`, `GAR-…`, `POL-…`).
- Migraciones `2026_11_01_000001_create_quotes_tables.php`, `2026_11_03_000001_create_service_tables.php`,
  `2026_11_07_000001_create_pos_tables.php`, `2026_11_11_000000_add_offline_fields_to_sales.php` y las demás que agreguen
  columnas o tablas ligadas a ventas, cotizaciones, clientes, órdenes de servicio, garantías o pólizas.
- `App\Models\Customer::generalPublic()`.

## Cambios
1. Nuevo `sistema/app/Console/Commands/ResetTestData.php`, firma
   `datos:reiniciar-pruebas {--force : Omite la confirmación} {--simular : Solo muestra lo que haría}`.
   Descripción: «Borra ventas, cotizaciones, servicio y clientes de prueba, regresa existencias y reinicia folios».
2. Antes de borrar, muestra una tabla con el conteo por tabla de lo que se borrará y un resumen de existencias a regresar
   (productos afectados y piezas de `stock` y `stock_24h`). Con `--simular` termina ahí sin modificar nada.
3. Sin `--force` pide confirmación escribiendo la palabra `REINICIAR` (no un sí/no); cualquier otra cosa cancela.
4. Respaldo antes de borrar: guarda en `storage/app/respaldos/reinicio-AAAAMMDD-HHMMSS.json` todas las filas que se van a
   borrar (por tabla) y las existencias actuales de los productos que se van a modificar. Si no puede escribir el respaldo,
   no borra nada y termina con error.
5. En una sola transacción (`DB::transaction`), en este orden:
   - Existencias: por cada partida de venta **no cancelada** con `product_id` existente, suma `stock_taken` a
     `products.stock` y `stock_24h_taken` a `products.stock_24h` (agrupado por producto, sin pasar por eventos ni
     `price_changes`). Si encuentras otro módulo que descuente existencias (p. ej. refacciones en órdenes de servicio),
     regrésalas con la misma lógica y repórtalo.
   - Borra: `cash_movements`, `sale_payments`, `sale_token_aliases`, `warranty_items` y `warranties` (todas: de venta y
     hechas a mano), `sale_items`, `sales`, `cash_sessions`, `quote_items`, `quotes`, `service_order_events`,
     `service_orders`, `service_visits`, `service_plans`, y cualquier otra tabla hija de estas que encuentres.
   - Columnas que apuntan a lo borrado desde tablas que se conservan (p. ej. `assistant_conversations.quote_id`): ponlas en
     NULL si la llave no lo hace sola; no borres esas filas.
   - Clientes: borra todos los `customers` excepto el de `Customer::generalPublic()` y cualquiera que siga referenciado por
     una tabla que se conserva (revisa con `Schema::getForeignKeys`; repórtalos en la salida).
   - `sequences`: borra las llaves que empiezan con `COT-`, `VTA-`, `OS-`, `GAR-`, `POL-`.
   - Antes de borrar, revisa con `Schema::getForeignKeys` que ninguna tabla conservada tenga una referencia restrictiva a
     lo que se borra; si la hay, aborta sin borrar nada y di cuál (igual que `DeleteTestQuotes`).
6. Archivos: si alguna de estas tablas guarda rutas de archivos en disco (fotos de órdenes de servicio, comprobantes,
   PDF), bórralos del disco después de que la transacción se confirme, y repórtalos en el conteo. Si no hay ninguno, dilo
   en la salida como hace `DeleteTestQuotes`.
7. Salida final: conteos borrados por tabla, productos y piezas regresadas, clientes conservados, ruta del respaldo y
   siguientes folios (`VTA-AAAA-0001`, `COT-AAAA-0001`, etc. con el formato real de `Folio`).
8. Nueva prueba `sistema/tests/Feature/ResetTestDataTest.php` (sigue el estilo de las pruebas existentes): siembra un
   producto con existencias, una venta completada que descontó piezas, una venta cancelada, una cotización, una orden de
   servicio, una garantía hecha a mano, una póliza, dos clientes y el público en general; corre el comando con `--force` y
   verifica: tablas vacías, existencias regresadas solo por la venta no cancelada, público en general conservado, llaves
   de `sequences` borradas, respaldo JSON creado. Otra prueba: con `--simular` no cambia nada.

## Terminado cuando
- El comando existe, se registra solo (revisa `bootstrap/app.php`) y no depende de archivos que no estén ya en el hosting
  (solo modelos y tablas existentes).
- Las dos pruebas nuevas pasan (yo las corro; tú no puedes correr PHP).

## No hagas
- No toques `products` salvo `stock` y `stock_24h`, ni `users`, `settings`, `categories`, `brands`, `product_images`,
  `price_changes`, `banners`, `builds`, `build_product`, `assistant_conversations` (solo poner en NULL su `quote_id`).
- No modifiques `DeleteTestQuotes.php` ni otros archivos fuera de los dos nuevos.
- No uses `TRUNCATE` ni desactives llaves foráneas.

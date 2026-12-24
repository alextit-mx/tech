# Encargo R43a: correcciones del punto de venta sin conexión

## Qué falla
1. **Folio provisional corto.** `offlineRef()` en `sistema/resources/js/pos/offline.ts` usa 4 caracteres (32^4).
   `sales.offline_ref` es único: si dos PCs generan el mismo folio, la segunda venta queda "con error" para siempre
   (ya está impresa con ese folio). Sube a **6** caracteres: `SC-AAMMDD-XXXXXX`. Ajusta la regex de
   `SaleController::sync` (`{6}`), las pruebas PHP y JS, los fixtures y la documentación (`docs/pos.md`, `docs/r43.md`)
   que mencionen el formato.
2. **Búsqueda exacta sin conexión.** En línea, `ProductSearch` da coincidencia exacta por SKU **o modelo**. En
   `localSearch(..., exact = true)` solo se compara SKU y GTIN: agrega el modelo (sin distinguir mayúsculas y
   comparando como lo hace `ProductSearch::compact`, sin espacios ni guiones si así lo hace). Agrega la prueba JS.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.

## No hagas
- No cambies nada más. No corras `verify.sh migrate` ni `all`. No escribas en la base de desarrollo.
  No hagas commit. No edites `.delegate/`.

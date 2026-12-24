Corregido: el caso del dueño aplica $17,270.17, muestra pendiente $0.00 y cambio $2,729.83, con “Cobrar” habilitado. Incluye sincronización automática, edición manual, botones rápidos, razones de bloqueo, F8 y plural correcto.

Archivos creados:

- [payments.ts](/home/tit/Projects/techcomputer/sistema/resources/js/pos/payments.ts)
- [payments.test.ts](/home/tit/Projects/techcomputer/sistema/resources/js/pos/payments.test.ts)

Archivos modificados:

- [PointOfSale.vue](/home/tit/Projects/techcomputer/sistema/resources/js/pages/admin/PointOfSale.vue)
- [PointOfSaleTest.php](/home/tit/Projects/techcomputer/sistema/tests/Feature/PointOfSaleTest.php)

Pasaron `verify.sh types`, `check`, `test` y `build`, además de Pint: **221 pruebas PHP y 62 JavaScript**. Se verificaron los pagos mixtos, F8 y errores del servidor junto al cobro.

Capturas con `playwright-cli`:

| Caso | 1440 | 390 |
|---|---|---|
| Dueño | [Ver](/tmp/r27b-capturas/dueno-1440.png) | [Ver](/tmp/r27b-capturas/dueno-390.png) |
| Mixto | [Ver](/tmp/r27b-capturas/mixto-1440.png) | [Ver](/tmp/r27b-capturas/mixto-390.png) |
| Aviso | [Ver](/tmp/r27b-capturas/aviso-1440.png) | [Ver](/tmp/r27b-capturas/aviso-390.png) |

[ZIP regenerado y comprobado](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261107.zip).

Se usó una base temporal; el hash de desarrollo permanece intacto. Sin archivos borrados, commits ni pendientes del encargo.
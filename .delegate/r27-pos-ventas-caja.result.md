F1 implementada: ventas, caja, pagos mixtos, existencias, garantías, conversión y cancelación.

- Pasan `types`, `check`, `test`, `build` y Pint: **209 pruebas PHP y 53 JavaScript**.
- Migración aplicada localmente.
- **24 archivos creados, 16 modificados, ninguno borrado**. Inventario, decisiones y pendientes en [docs/r27.md](/home/tit/Projects/techcomputer/sistema/docs/r27.md).
- **16 capturas** en `/tmp/r27-capturas/{pos,venta,caja,corte}-{1440,390}-{light,dark}.png`; rutas completas en el reporte.
- ZIP regenerado: [app-20261107.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261107.zip).

Sin commits ni cambios al sitio público. F2/F3 quedan fuera del alcance; falta verificar las migraciones contra una instancia MySQL.

**Incidencia:** el primer intento de previsualización registró sesiones/caché en desarrollo. Se corrigió el aislamiento antes de operar el POS. Los datos de negocio existentes permanecen intactos.
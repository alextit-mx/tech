R53 quedó implementado. **Admin → Fichas pendientes → Cobertura de fotos** muestra el reporte por marca, ordenado por productos con existencias y sin foto. La pantalla, el CSV y `catalogo:icecat-reporte` comparten el corte que se actualiza al terminar cada corrida real.

Icecat ahora valida el GTIN, normaliza los números de parte, aplica alias de marca configurables y guarda el mensaje de error. Los 400, 0 y 5xx se reintentan tras 24 horas, hasta tres intentos automáticos por consulta. `--reintentar-errores` permite adelantarlos. Los 403 y 404 conservan los 30 días.

En la muestra de **33 consultas GTIN con 400 histórico**, una pasó a 200, otra a 403, 28 siguieron en 400 y tres se descartaron por GTIN inválido. En toda la base local, los productos con búsqueda por número de parte subieron de **2,205 a 3,281**. Los productos sin consulta pasaron de **3 a 7** al retirar GTIN inválidos. [Diagnóstico, simulación y pasos para cPanel](/home/tit/Projects/techcomputer/sistema/docs/r53.md)

- **Archivos:** 5 creados, 7 modificados y 0 borrados. Los cambios abarcan Icecat, los comandos, Fichas pendientes, sus rutas y las pruebas.
- **Verificación:** `types`, `check`, `test`, `build` y Pint en verde. Pasaron 326 pruebas de PHP y 149 de JavaScript. Se verificó el SHA-256 de la base local.
- **Pendiente:** subir los cambios a cPanel y ejecutar el primer lote de recuperación en el hosting.
R29 implementado: impresión directa ESC/POS, cajón con registro de apertura manual y respaldo del navegador.

- **Verificaciones:** types, check, test, build y Pint pasan. **230 pruebas PHP, 69 JavaScript y 6 Go**, con `-race` y `go vet`. Flujo comprobado en Chromium con agente simulado.
- **Ejecutable:** [TechComputerImpresion.exe](/home/tit/Projects/techcomputer/sistema/public/descargas/TechComputerImpresion.exe), **10,613,248 bytes (10.12 MiB)**.
- **ZIP:** [app-20261107.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261107.zip), íntegro y con el mismo ejecutable y sus licencias.

Se crearon el agente, generador ESC/POS, cliente, Form Request, pruebas y licencias. Se actualizaron los controladores, rutas, pantallas de POS/venta/caja/ajustes, composable, empaquetador y documentación. El [reporte R29](/home/tit/Projects/techcomputer/sistema/docs/r29.md) contiene el inventario completo. No se borraron archivos previos ni se hicieron commits o escrituras en la base de desarrollo.

| Dependencia | Versión | Licencia |
|---|---|---|
| systray | 1.12.2 | Apache-2.0 |
| alexbrainman/printer | v0.0.0-20200912035444-f40f26f0bdeb | BSD-3-Clause |
| x/sys | 0.49.0 | BSD-3-Clause |
| godbus/dbus, indirecta | 5.1.0 | BSD-2-Clause |
| rsrc, compilación | 0.10.2 | MIT |
| Go | 1.27.3 | BSD-3-Clause |

Versiones, fuentes y licencias completas en el reporte y dentro del ejecutable. Sin paquetes PHP o JavaScript nuevos.

**Pendiente:** probar en Windows con la térmica y el cajón reales: controlador RAW, acentos, corte, pin, bandeja e inicio automático. Los pasos para el dueño están en [docs/pos.md](/home/tit/Projects/techcomputer/sistema/docs/pos.md).
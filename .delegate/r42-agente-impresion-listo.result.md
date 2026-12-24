Implementado R42. Las banderas de Windows ahora son avisos en `detail` y no bloquean la impresión. El portal acepta agentes 1.0.0 y muestra los nuevos mensajes.

Generado [TechComputerImpresion.exe 1.0.1](/home/tit/Projects/techcomputer/sistema/public/descargas/TechComputerImpresion.exe).

Verificaciones: agente, `verify.sh types`, `verify.sh test` (94 JS y 257 PHP), build y Pint pasaron. `npm run check` solo falla por formato previo en `docs/seo-auditoria.md`; los TypeScript modificados pasan.

Archivos modificados:

- `herramientas/impresion/`: `backend_windows.go`, `server.go`, `page.go`, `config.go`, `server_test.go`, `build.sh`, `licenses/README.txt`.
- `sistema/`: `resources/js/pos/printer.ts`, `printer.test.ts`, `docs/pos.md`, `public/descargas/LICENCIAS-impresion.txt`.

Creado: `herramientas/impresion/printer_status.go`. Ningún archivo borrado.

Pendiente: instalar el ejecutable y comprobarlo físicamente con la POS58.
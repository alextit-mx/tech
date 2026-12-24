# Encargo R42: el agente de impresión no debe bloquearse por el estado que reporta Windows

## Problema real (producción)
Impresora USB "POS58 Printer" en Windows. En el agente, **Imprimir prueba sí imprime**, pero
`http://127.0.0.1:17891/status` responde:
`{"agent":"TechComputerImpresion","printer":"POS58 Printer","ready":false,"version":"1.0.0","width":80}`.
Como `ready` es `false`, el portal (`printDirect`) no usa el agente y abre el diálogo del navegador.
Causa: `windowsBackend.Ready` (`herramientas/impresion/backend_windows.go`) lee `GetPrinterW` nivel 6 y marca
"no lista" con banderas como OFFLINE/ERROR/PAUSED. Los controladores baratos de térmicas reportan "sin conexión"
aunque imprimen bien. El estado del controlador no es confiable y no debe bloquear.

## Lee primero
- `herramientas/impresion/backend_windows.go`, `server.go`, `page.go`, `config.go`, `server_test.go`
- `sistema/resources/js/pos/printer.ts` y `printer.test.ts`, `sistema/resources/js/composables/useTicketPrinting.ts`
- `sistema/docs/pos.md` (sección "Agente de impresión")

## Cambios
1. **Agente, `Ready`:** una impresora local está lista si está configurada y `OpenPrinterW` la abre (existe).
   Las banderas de estado de Windows ya **no** bloquean. La de red sigue igual (conexión TCP).
2. **Agente, detalle informativo:** lee el estado de Windows solo para describirlo. `/status` agrega `"detail"`:
   cadena vacía si no hay nada que avisar; si hay banderas, un texto corto en español de México
   (p. ej. "Windows la reporta sin conexión", "pausada", "sin papel", "con error"; varias separadas por coma).
   Ajusta la interfaz `Backend` como convenga (p. ej. `Ready(Config) (bool, string)`).
3. **Agente, página de configuración (`page.go`):** muestra el detalle junto a la impresora. Si el nombre de la
   impresora contiene "58" y el ancho guardado es 80, muestra el aviso: "Esta impresora parece de 58 mm: elige
   58 mm o el ticket saldrá cortado."
4. **Agente:** versión `1.0.1`. Actualiza `server_test.go` (backend falso con detalle; `ready` verdadero aunque haya
   detalle; `/status` incluye `detail`).
5. **Portal, `printer.ts`:** `AgentStatus` con `detail?: string` (el agente 1.0.0 no lo manda: debe seguir
   aceptándose). `printerLabel`:
   - sin agente → "Sin agente: se imprimirá desde el navegador" (igual que hoy);
   - agente con `ready: false` → "Agente activo, pero la impresora no está lista[: detalle]. Se imprimirá desde el
     navegador.";
   - listo con detalle → "Impresora lista: {nombre} · {ancho} mm · Aviso: {detalle}".
   Actualiza `printer.test.ts` con esos casos.
6. **`sistema/docs/pos.md`:** agrega "Si la prueba imprime pero el portal abre el diálogo": abrir
   `http://127.0.0.1:17891/status` en el mismo navegador y revisar `ready`; elegir el ancho correcto del rollo;
   descargar el agente 1.0.1 desde Configuración → Ticket y reemplazar el anterior (Salir desde el ícono, sustituir
   el `.exe`, abrirlo de nuevo).
7. Compila: `bash herramientas/impresion/build.sh` (deja el `.exe` en `sistema/public/descargas/`).

## Terminado cuando
- `bash herramientas/impresion/test.sh` pasa.
- `bash herramientas/impresion/build.sh` genera `sistema/public/descargas/TechComputerImpresion.exe` versión 1.0.1.
- `bash .delegate/verify.sh types` y `bash .delegate/verify.sh test` pasan.
- Reporta los archivos cambiados.

## No hagas
- No toques el renderizado ESC/POS del servidor (`app/Support/Escpos/*`) ni la base de datos.
- No corras `verify.sh migrate` ni `verify.sh all`. No hagas commit. No edites `.delegate/`.

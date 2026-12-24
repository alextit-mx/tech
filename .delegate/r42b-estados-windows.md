# Encargo R42b: corregir los textos de estado de Windows del agente

## Qué falla
`herramientas/impresion/printer_status.go` asigna mal dos banderas `PRINTER_STATUS_*` de winspool:
- `0x40000` es `PRINTER_STATUS_NO_TONER`, no "requiere intervención";
- `0x100000` es `PRINTER_STATUS_USER_INTERVENTION`, no "sin memoria";
- "sin memoria" es `0x200000` (`PRINTER_STATUS_OUT_OF_MEMORY`).

## Cambios
1. `printer_status.go`: `0x100000` → "requiere intervención"; `0x200000` → "sin memoria"; quita `0x40000` (las
   térmicas no usan tóner). Deja el resto igual.
2. Si hay prueba de `windowsStatusDetail`, ajústala; si no hay, agrega una prueba en `server_test.go` (o en un
   `printer_status_test.go` sin build tag) que cubra `0x80|0x100000` → "Windows la reporta sin conexión,
   requiere intervención".
3. Recompila: `bash herramientas/impresion/build.sh`.

## Terminado cuando
- `bash herramientas/impresion/test.sh` pasa y `build.sh` deja el `.exe` nuevo en `sistema/public/descargas/`.

## No hagas
- No toques nada fuera de `herramientas/impresion/` salvo el `.exe` y las licencias que genera `build.sh`.
  No hagas commit. No edites `.delegate/`.

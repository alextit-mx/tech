# Encargo R29: agente de impresión directa (ticket sin diálogo y cajón de dinero)

## Objetivo
Al cobrar, el ticket sale impreso al instante en la térmica del mostrador **sin diálogo de Windows**, y el cajón de
dinero se abre si hubo efectivo. El dueño tiene una **impresora genérica USB** (Xprinter, 3nStar o similar, ESC/POS)
con **cajón conectado a la impresora**. La impresión por navegador de R28 se queda como respaldo.

Arquitectura:
- un programa pequeño para Windows, el **agente**, escucha solo en `127.0.0.1`;
- el portal le manda bytes ESC/POS que genera el servidor;
- el agente los escribe en RAW a la impresora elegida.

## Lee primero
- `sistema/docs/pos.md` y `sistema/docs/r28.md`: el ticket HTML, sus ajustes (`ticket_width`, `ticket_footer` y
  `ticket_auto_print`), el QR (`chillerlan/php-qrcode`) y el logo de ticket (`Branding`).
- `resources/js/pages/admin/PointOfSale.vue`, `Sale.vue`, `Cash.vue` y `resources/js/pos/`.

## Parte A · El agente (Go)
- **Código y compilación:**
  - código en `herramientas/impresion/` (módulo Go propio);
  - se compila desde WSL con Docker (imagen oficial `golang`, versión estable) en `GOOS=windows GOARCH=amd64`,
    `-ldflags "-H=windowsgui -s -w"`, con ícono;
  - el script `herramientas/impresion/build.sh` deja `sistema/public/descargas/TechComputerImpresion.exe`;
  - el `.exe` va en `.gitignore`;
  - `herramientas/empaquetar.sh` lo compila, o falla con un mensaje claro si no existe, y lo incluye en el zip.
- **Librerías:** solo con licencias permisivas (MIT, BSD o Apache), por ejemplo `github.com/alexbrainman/printer`
  para listar impresoras e imprimir en RAW por el spooler, `fyne.io/systray` para el ícono junto al reloj y
  `golang.org/x/sys/windows/registry` para el arranque con Windows. Reporta las versiones y las licencias.
- **Servidor local** en `127.0.0.1:17891`, nunca en `0.0.0.0`:
  - `GET /status`: versión, impresora configurada, ancho (58 u 80) y si está lista;
  - `GET /printers`: impresoras instaladas;
  - `POST /print`, con `{"data": "<base64 ESC/POS>"}`: imprime en RAW;
  - `POST /drawer`: abre el cajón (ESC p, pin 2 por defecto, configurable a pin 5);
  - `POST /test`: ticket de prueba generado por el agente, con muestras de acentos (ñ á é í ó ú ü ¿ ¡ $) en las
    páginas de códigos 1252, 850 y 858, cada una con su etiqueta, para que el dueño vea cuál sale bien;
  - `GET /`: página de configuración.
- **Seguridad:**
  - solo acepta peticiones con `Origin` en la lista permitida, que por defecto es `https://techcomputer.com.mx`,
    `https://www.techcomputer.com.mx` y `http://localhost:8000` (editable en la configuración);
  - responde los preflight `OPTIONS` con CORS y `Access-Control-Allow-Private-Network: true`;
  - `GET /` y `GET /status` responden sin `Origin`; las acciones requieren `Origin` permitido o venir de la propia
    página de configuración, con un token anti-CSRF.
- **Página de configuración** en español, sencilla, con el rojo de la marca:
  - elegir la impresora instalada o "Impresora de red" (IP y puerto 9100, RAW por TCP);
  - papel de 58 u 80 mm;
  - pin del cajón;
  - orígenes permitidos;
  - "Iniciar con Windows" (registro `HKCU\...\Run`);
  - botones "Imprimir prueba" y "Abrir cajón".
  - Guarda en `%APPDATA%\TechComputerImpresion\config.json`.
- **Comportamiento:**
  - una sola instancia: si el puerto ya está ocupado por el agente, abre la página de configuración y sale;
  - la primera vez abre la configuración;
  - menú del ícono junto al reloj: Configurar, Imprimir prueba, Abrir cajón, Salir.
- **Pruebas Go** (corren en Linux con Docker): manejadores con una impresora falsa, CORS, orígenes rechazados,
  preflight, `/print` con base64 inválido y la carga y guardado de la configuración.

## Parte B · El servidor y el portal
1. **Generador ESC/POS propio en PHP** (`app/Support/Escpos/`), sin librerías viejas:
   - inicializa con `ESC @` y selecciona la página de códigos (ESC t n) según el ajuste `ticket_codepage` (1252 por
     defecto, 850 o 858), convirtiendo el texto UTF-8 a esa página;
   - alineación, negrita, doble tamaño y separadores;
   - columnas de 32 caracteres a 58 mm y de 48 a 80 mm;
   - logo del ticket en ráster `GS v 0`, monocromo con umbral y GD, de 384 puntos a 58 mm y 576 a 80 mm;
   - QR en ráster generado con chillerlan, para que funcione en impresoras genéricas;
   - avance y corte parcial (`GS V 66 0`);
   - pulso de cajón opcional.
   - El contenido es el mismo del ticket HTML de R28.
2. **Rutas autenticadas** que devuelven `{data: base64}`:
   - `GET /admin/ventas/{sale}/ticket.escpos?ancho=58|80&cajon=0|1`;
   - la equivalente del corte de caja.
3. **Ajustes nuevos** (solo el dueño), en Configuración → Ticket:
   - `ticket_codepage`;
   - `cash_drawer_enabled`, "Abrir cajón al cobrar en efectivo", **encendido por defecto**;
   - un enlace "Descargar agente de impresión (Windows)" a `/descargas/TechComputerImpresion.exe`, con los pasos
     de instalación en corto.
4. **Cliente del agente en el portal** (`resources/js/pos/printer.ts`, con pruebas):
   - detecta el agente con `/status` y tiempo de espera corto;
   - en el punto de venta muestra un indicador: "Impresora lista: XP-80C · 80 mm" o "Sin agente: se imprimirá
     desde el navegador".
5. **Al cobrar**, con `ticket_auto_print`:
   - con agente: pide el ESC/POS con el ancho que reporta el agente, y `cajon=1` si hubo efectivo y está el ajuste;
     lo manda a `/print` y muestra "Ticket impreso";
   - sin agente o si falla: la impresión por navegador de R28, con un aviso.
   - "Imprimir ticket", la reimpresión y el corte usan lo mismo.
6. **Botón "Abrir cajón"** en el punto de venta, solo con caja abierta y agente:
   - registra en la caja un movimiento de tipo `drawer` con importe 0 y motivo "Apertura manual" (ajusta el cálculo
     del corte para que no le afecte);
   - si `cash_movements.type` no admite el tipo, agrega una migración que solo amplíe valores, sin perder datos.
7. **Documentación:** sección "Agente de impresión" en `sistema/docs/pos.md`, en pasos simples para el dueño:
   - descargar y ejecutar;
   - SmartScreen: "Más información" → "Ejecutar de todas formas", porque el programa no está firmado;
   - permitir el aviso del navegador para acceder a dispositivos de la red local;
   - elegir la impresora y el papel;
   - imprimir la prueba y elegir la página de códigos;
   - "Iniciar con Windows".
8. **Pruebas PHP:**
   - el generador: inicialización, página de códigos y acentos, columnas a 32 y 48, encabezado ráster con medidas
     correctas, corte y pulso de cajón solo cuando corresponde;
   - las rutas: permisos y ancho.
9. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`; debe incluir el `.exe`.

## IMPORTANTE
- No escribas en la base de desarrollo (base temporal para cualquier vista previa). Solo migraciones que agreguen o
  amplíen.
- Sin F3. No cambies el sitio público ni el diseño del resto del portal.
- Nada de secretos en el repo (ningún binario en git). No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, y también las pruebas Go.
- Existe `sistema/public/descargas/TechComputerImpresion.exe`.
- Reportas los archivos creados y cambiados, las librerías con versión y licencia, el tamaño del `.exe` y el nombre
  del zip.

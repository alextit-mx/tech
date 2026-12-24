# Encargo R28: punto de venta, fase F2 (ticket, QR y página pública)

## Lee primero
- `sistema/docs/pos.md`, **sección F2** y "Reglas generales".
- `sistema/docs/r27.md`: lo que ya existe de F1 y sus decisiones.
- Logos: `app/Support/Branding.php`, `resources/js/components/LogoSetting.vue` y la sección Logotipos de
  `resources/js/pages/admin/Settings.vue`.
- Garantías: `TrackingController`, `/garantia`, y el layout Blade del sitio para la identidad gamer HUD.

## Cambios
1. **Ticket de venta y ticket de corte de caja:** HTML para imprimir desde el navegador, como describe F2.
   - Ancho según el ajuste `ticket_width` (80 o 58 mm), con márgenes 0, monoespaciado o sans legible, negro puro sin
     grises claros (en térmica se pierden).
   - En 58 mm las partidas se acomodan en dos líneas sin cortar importes.
   - "Imprimir ticket" en el detalle de la venta y en la pantalla de venta terminada; hoy está deshabilitado y debe
     funcionar.
   - Se imprime desde un iframe oculto. Con `ticket_auto_print` encendido, se imprime solo al cobrar.
   - "Imprimir corte" en el historial de caja.
2. **Logo del ticket:** tipo nuevo `ticket` en `Branding`, en las rutas de logos (`whereIn`) y en Ajustes, con su
   tarjeta.
   - Si no hay logo propio, usa el del PDF con escala de grises y alto contraste.
   - Recomendación en la tarjeta: PNG en blanco y negro, de unos 400 px de ancho.
3. **QR en SVG generado en el servidor:** agrega una librería PHP pura con licencia MIT o Apache (por ejemplo
   `chillerlan/php-qrcode` o `bacon/bacon-qr-code`), compatible con PHP 8.3 y sin extensiones raras (solo las que ya
   usa el proyecto). Debe quedar en `composer.json` y `composer.lock` e incluirse en el zip.
   - Apunta a `url('/venta/'.$sale->public_token)`, con nivel de corrección M y un tamaño que se lea bien a 58 mm.
4. **Página pública `/venta/{token}`** (Blade, identidad gamer HUD del sitio):
   - lo que pide F2: folio, fecha, partidas, total, garantía de cada pieza con estado y vencimiento, cliente solo
     con iniciales y liga a `/garantia`;
   - si la venta está cancelada, lo indica;
   - `noindex`, límite de peticiones y 404 si el token no existe;
   - deja preparado, sin implementar, el lugar del botón "Facturar mi compra" para F3.
5. **Ajustes** (solo el dueño): `ticket_width` (80 o 58), `ticket_footer` (texto) y `ticket_auto_print` (sí o no),
   en una sección "Ticket" de Configuración.
6. **Documentación:** agrega a `sistema/docs/pos.md` una sección "Configurar la impresora térmica en Windows" en
   pasos simples:
   - instalar el controlador;
   - el tamaño de papel de 80 o 58 mm y los márgenes en ninguno;
   - elegirla como predeterminada;
   - el acceso directo de Chrome o Edge con `--kiosk-printing` para imprimir sin diálogo.
7. **Pruebas:**
   - el ticket muestra los datos de la venta, los pagos, el cambio y el QR con la URL correcta;
   - el ancho cambia con el ajuste;
   - un vendedor no cambia los ajustes del ticket;
   - la página pública con un token válido, uno inválido (404) y una venta cancelada;
   - el cliente aparece con iniciales;
   - el logo de ticket con y sin logo propio;
   - el ticket de corte.
8. **Capturas** con `playwright-cli`:
   - el ticket a 80 mm (unos 302 px de ancho) y a 58 mm (unos 219 px), y el ticket de corte;
   - la página pública a 1440 y a 390.
   - Usa una base temporal como en R27, nunca `database/database.sqlite`. Guárdalas en `/tmp` y reporta sus rutas.
9. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- **No escribas en la base de desarrollo:** previsualiza con base temporal y `--no-reload`, como cerraste R27. Si
  necesitas migración, solo agrega columnas o tablas.
- No hagas F3. No toques el diseño del resto del sitio.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos creados y cambiados, la librería de QR con su versión y licencia, las rutas de las capturas
  y el nombre del zip.

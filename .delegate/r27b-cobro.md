# Encargo R27b: corrección del cobro en el punto de venta

## Qué falla (lo reportó el dueño con una captura)
Venta de una pieza de $17,270.17, un pago en Efectivo con "Importe aplicado" **vacío** y "Efectivo recibido" en 20000.
La pantalla muestra:
- Pendiente $17,270.17 y **Cambio en efectivo $20,000.00**. El cambio se calcula contra un importe aplicado de 0.
- El botón **"Cobrar $17,270.17" deshabilitado, sin decir por qué.** Para el dueño, "en ningún momento me da forma de
  cobrar". "Aplicar saldo pendiente" existe, pero no es evidente.
- "Carrito · 1 piezas" (plural incorrecto).

Archivo principal: `resources/js/pages/admin/PointOfSale.vue`, más lo que use del servidor (`SaleRequest`,
`SaleService`).

## Corrección
1. **Saca el cálculo de pagos a un módulo puro** (por ejemplo `resources/js/pos/payments.ts`) con pruebas unitarias,
   y que la pantalla lo use.
2. **El importe aplicado se llena solo:**
   - el primer pago toma el total y se mantiene sincronizado con el total (si cambian el carrito o el descuento)
     mientras el vendedor no lo edite a mano;
   - cada pago que se agrega toma el saldo pendiente;
   - al editarlo a mano, deja de sincronizarse.
   - "Aplicar saldo pendiente" se queda para corregir a mano.
3. **Efectivo:**
   - el campo principal es **"Recibido"**;
   - aplicado automático = mínimo entre lo recibido y el saldo que le toca a ese pago;
   - cambio = máximo entre 0 y (recibido − aplicado). Nunca se calcula el cambio contra un aplicado vacío o en 0.
   - Si lo recibido no alcanza para su importe aplicado, aparece "Falta efectivo: $X" en ese pago.
   - Botones rápidos bajo "Recibido": **Exacto** y dos o tres billetes sugeridos (siguiente múltiplo de 100, de 500 y
     de 1000 sobre el saldo, sin repetir).
4. **"Cobrar" siempre explica:**
   - se habilita cuando hay piezas, la caja está abierta, el pendiente es $0.00 y cada efectivo cubre su aplicado;
   - si no se puede, arriba del botón aparece la razón concreta ("Falta cubrir $X", "Falta efectivo: $X", "Agrega
     productos", "Abre tu caja");
   - F8 hace lo mismo: cobra, o enfoca el campo que falta y muestra la razón.
5. Plural correcto: "1 pieza" y "2 piezas".
6. **Servidor:** mantiene la regla de que los importes aplicados suman exactamente el total y que el cambio solo
   existe en efectivo. Revisa que lo que manda la pantalla cumpla y que el error del servidor, si lo hay, se vea junto
   al cobro.
7. **Pruebas:**
   - unitarias del módulo: un efectivo con recibido mayor al total; pago exacto; mixto (efectivo y débito) con cambio
     solo del efectivo; recibido insuficiente; sincronización con el total y la edición manual;
   - Feature: venta de un pago en efectivo con recibido mayor al total que guarda el cambio correcto.
8. **Capturas** con `playwright-cli` (base temporal, nunca `database/database.sqlite`), a 1440 y a 390:
   - el caso del dueño: una pieza de $17,270.17 y recibido 20000, con aplicado 17,270.17, pendiente 0, cambio
     $2,729.83 y Cobrar habilitado;
   - un mixto;
   - el aviso de por qué no se puede cobrar.
9. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No escribas en la base de desarrollo. No cambies otras pantallas ni el sitio público.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados y las rutas de las capturas.

# Encargo R30b: correcciones de R30 y verificación pendiente

Docker ya está disponible (Docker Desktop encendido; `techcomputer-php:8.3` existe). Lee `sistema/docs/r30.md`.

## Qué falla en la revisión
1. **Reintento de fotos sin fin** (`Icecat::isPending($product, true)`).
   - Hoy, un producto encontrado con galería y 0 fotos queda pendiente para siempre.
   - Si sus descargas fallan siempre (404, `ValidationException` de `WebpImage`, tiempo agotado), cada corrida lo
     vuelve a tomar. Como esos productos van primero en la cola y cuentan para `--limit=25`, unos cuantos atorados
     frenan todo el catálogo.
   - **Corrección:** registra el intento de fotos por producto, sin migración (por ejemplo, en la caché de Icecat con
     una clave por producto: fecha, si terminó por falta de tiempo y cuántas bajó). Un producto con galería y 0
     fotos vuelve a la cola:
     - de inmediato, si el intento anterior se cortó por el tiempo o nunca hubo intento;
     - **a los 30 días**, si el intento terminó y no se pudo bajar ninguna foto.
   - `remaining` usa la misma regla.
   - Prueba: galería con URLs que devuelven 404; no se reintenta en la siguiente corrida y sí después de 30 días.
     Otra prueba: un intento cortado por tiempo sí se reintenta en la siguiente corrida.
2. **`IcecatSpecs::generic()` borra datos que no son manuales ni de Icecat.**
   - Hoy solo conserva las filas `manual`; cualquier otra fila existente de un producto fuera del armador (de la
     importación, derivada, `supuesto`, etc.) se pierde.
   - **Corrección:** conserva toda fila cuya fuente no sea `icecat`, y reemplaza solo las de fuente `icecat`.
   - Revisa en la copia temporal cuántos productos fuera del armador ya tienen `specs` y con qué fuentes, y repórtalo.
   - Prueba: una fila con otra fuente sobrevive.
3. **`.delegate/verify.sh test` puede salir con 0 aunque PHP falle** (lo anotaste en r30.md). Corrígelo para que
   propague el código de salida real de PHPUnit, Pint y wayfinder.

## Verificación que faltó
- Corre PHPUnit completo y Pint. Reporta el conteo real de pruebas que pasan; no basta el código de salida.
- `bash .delegate/verify.sh types`, `check`, `test` y `build`.
- **Prueba real limitada** con la copia temporal `storage/app/icecat-muestras/r30/database.sqlite` y tu
  `simulate.php`: `--simular --limit=15` en productos fuera del armador. Reporta:
  - cuántos encontró y por qué método;
  - 3 ejemplos completos (nombre, título de Icecat, ficha y descripción corta);
  - las coincidencias dudosas, si el título de Icecat no corresponde al producto.
  - Si hay coincidencias erróneas por número de parte, endurece la regla y repite.
- Regenera el zip con `bash herramientas/empaquetar.sh --solo-app` y reporta su nombre.

## IMPORTANTE
- La base de desarrollo `database/database.sqlite` no se toca (confirma su SHA-256 al final). Sin migraciones.
- No cambies nada fuera de lo de Icecat, `verify.sh`, sus pruebas y `docs/r30.md`.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- Pasan todas las verificaciones con conteos reales.
- `docs/r30.md` se actualiza con los resultados reales de la simulación y las correcciones.

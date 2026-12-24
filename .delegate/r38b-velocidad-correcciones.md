# Encargo R38b: termina R38 y corrige dos retrocesos

La ronda R38 se cortó porque **se acabó la cuota de Codex**, después de la verificación y durante la medición final.
El código está en el árbol de trabajo; `docs/seo-auditoria.md` ("R38 implementada") y `DEPLOY.md` ya están
actualizados. Las mediciones están en `/tmp/r38/` (`antes-local.log`, `despues.log`, `despues-final.log` y
`despues-armador-final.log`).

## Qué falla en la revisión
Comparación de las medianas locales de Lighthouse móvil, antes → después:

| Página | Rendimiento | LCP | Notas |
|---|---|---|---|
| Inicio | 0.60 → 0.64 | 1.71 → 1.74 s | TBT de unos 5,970 → 2,430 ms: bien |
| Categoría | 0.82 → 0.99 | igual | CLS de 0.33 → 0.016: bien |
| **Producto** | 0.99 → 0.93–0.98 | **1.56 → 2.25–3.06 s** | **Retroceso** |
| **Arma tu PC** | 0.45 → 0.32–0.40 | **3.96 → 4.7–8.6 s** | **Retroceso** |
| Servicio | 0.99 → 0.99 | igual | Sin cambio |

1. **Producto, LCP peor.** Averigua la causa con la traza de Lighthouse: cuál es ahora el elemento LCP y por qué
   tarda. Posibles causas:
   - `srcset` o `sizes` que eligen una variante que no existe y caen a la original tarde;
   - `fetchpriority` en el elemento equivocado;
   - la galería ocultando la primera foto;
   - el póster o el CSS nuevo bloqueando.

   Corrige hasta que el LCP sea **igual o mejor que antes** (al menos 1.6 s en esta misma medición), sin perder la
   mejora de CLS.
2. **Arma tu PC, LCP y rendimiento peores.**
   - Revisa qué cambió en `resources/js/builder/main.ts`, `builder.blade.php` y la reserva de altura.
   - El LCP no debe empeorar: el contenido visible inicial (encabezado HTML del armador o el cargador) debe pintarse
     igual de rápido que antes, y reservar la altura no debe retrasar el primer pintado.
   - En producción el CLS era de 0.801; confirma que la reserva lo resuelve **sin** empeorar el LCP. Si hace falta,
     mide también simulando el estado de producción (pie visible antes de montar Vue).
3. **Mediciones:**
   - repite las 3 corridas de **producto** y **armador**, una a la vez, cerrando el navegador entre corridas;
   - completa la tabla antes y después de las 5 páginas en `docs/seo-auditoria.md`.

## También
- Regenera el zip con `bash herramientas/empaquetar.sh --solo-app`. La R38 no alcanzó a hacerlo; el último es de
  R33.
- Las capturas de R38 ya existen en `/tmp/r38-capturas/`. Repite solo las de producto y armador si cambias su
  aspecto (no debería).

## IMPORTANTE
- Un solo navegador a la vez y revisa `free -m`. No escribas en la base de desarrollo. Sin migraciones ni secretos.
  No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, con los conteos reales.
- Producto y armador ya no retroceden frente al "antes", con la tabla completa.
- Reportas la causa de cada retroceso, los archivos cambiados y el nombre del zip.

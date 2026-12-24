# Encargo R31 (continuación): termina la ronda interrumpida

La ronda `.delegate/r31-armador-fluidez-movil.md` se cortó por un **reinicio de WSL a las 11:22**. Estabas en la
medición base con Playwright (`/tmp/r31-runtime/baseline-run.sh`); `/tmp` pudo haberse perdido.

El trabajo parcial está en el árbol de trabajo:
- `BuildLab.vue`, `builder.css`, `scene.ts` y `sfx.ts`;
- los nuevos `navigation.ts`, `navigation.test.ts`, `queue.ts` y `queue.test.ts`.

El encargo original sigue siendo la referencia. Lee `.delegate/r31-armador-fluidez-movil.md` y su registro
`.delegate/r31-armador-fluidez-movil.log`.

## Qué hacer
1. Revisa lo ya hecho contra los puntos 1 a 7 del encargo original y completa lo que falte. No rehagas lo que ya está
   bien.
2. **Medición "antes":**
   - el índice de git tiene el estado anterior a R31; obtén las versiones previas con `git show :<ruta>`;
   - mídelas en una copia aparte;
   - **no** uses `git stash`, `git checkout` ni `git restore` sobre el árbol de trabajo.
3. **Cuida la memoria**, porque el reinicio pudo deberse a eso:
   - un solo navegador de Playwright a la vez, sin interfaz;
   - ciérralo al terminar cada medición o captura;
   - revisa `free -m` antes de cada una; si quedan menos de 2 GB libres, detente y repórtalo;
   - no dejes servidores de vista previa corriendo al terminar.

## IMPORTANTE
- Lo mismo del encargo original: base temporal (nunca escribir en `database/database.sqlite`), sin migraciones, sin
  secretos y sin commit.

## Terminado cuando
- Se cumple el "Terminado cuando" del encargo original:
  - verificaciones con conteos reales;
  - medición antes y después;
  - archivos cambiados;
  - capturas en `/tmp/r31-capturas/`;
  - zip regenerado.
- Además, reporta la memoria libre al final.

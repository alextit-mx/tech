# Encargo R47 (continuar): la ronda anterior se interrumpió

La ronda `r47-animacion-fondo.md` se cortó a la mitad (se cerró la sesión). Léela completa: el objetivo y las reglas
siguen igual. Ya hay cambios parciales tuyos sin terminar en:
`resources/js/site/emblem.js`, `resources/js/site/emblem-bloom.js`, `resources/js/site/pages/home.js`,
`resources/css/site-performance.css`, `docs/seo-auditoria.md` y `tests/e2e/home-emblem.spec.ts` (nuevo).
Revisa esos cambios con `git diff` (y `git diff --cached` para lo de rondas previas), decide qué sirve y termina la
tarea. Es posible que `/tmp` se haya borrado (capturas, worktree de `HEAD`, bibliotecas de Chromium): vuelve a
prepararlos si los necesitas.

## Archivos que NO debes tocar (los está escribiendo Claude en paralelo: chatbot)
`app/Services/Assistant/*`, `app/Http/Controllers/Site/AssistantController.php`, `config/services.php`,
`app/Models/Quote.php`, `resources/js/site/assistant.js`, `resources/css/assistant*.css`, las rutas `/asistente/*`
y el `RateLimiter` de `routes/site.php`, el botón `.assistant-fab` de `layouts/site.blade.php`, el bloque del
asistente al final de `resources/js/site/main.js` y `tests/Feature/AssistantTest.php`.
Si `verify.sh` falla solo por esos archivos, repórtalo y no los corrijas.

## Terminado cuando
- Lo mismo que en `r47-animacion-fondo.md` (capturas en `/tmp/r47/`, causa exacta, animación como en `HEAD`,
  Playwright de movimiento, mediciones en `docs/seo-auditoria.md`).
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan (salvo fallas ajenas descritas arriba).

## No hagas
- No toques el fondo de Arma tu PC. No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo.
  No hagas commit. No edites `.delegate/`.

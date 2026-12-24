Implementado: el scope ahora es `/admin` y se desregistran ambos scopes anteriores. Chromium confirmó que navegar a `/admin` sin red muestra la consulta.

Archivos modificados:

- `resources/js/pos/serviceWorker.ts`
- `resources/js/pos/registration.test.ts`
- `tests/e2e/offline-pos.spec.ts`
- `docs/r44.md`

Pasaron `verify.sh types`, `check`, `test` (incluido Pint) y `build`: 149 pruebas JS, 275 PHP y 5 Playwright.

Sin archivos creados o borrados, sin commits, sin editar `.delegate/` ni escribir en la base de desarrollo. Sin pendientes.
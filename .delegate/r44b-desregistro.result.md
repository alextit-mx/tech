Listo. Solo cambié:

- `resources/js/pos/serviceWorker.ts`: normaliza la diagonal final del scope del POS, desregistra `/admin/` y conserva `/admin`.
- `resources/js/pos/registration.test.ts`: cubre los cuatro scopes solicitados.

Pasaron `verify.sh types`, `check`, `test` y `build`: 149 pruebas JS y 275 PHP. Pint se ejecutó mediante el verificador.

Sin migraciones, commits ni cambios en `.delegate/`. Nada pendiente.
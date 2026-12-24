R23 terminado. Acceso discreto en el pie, logout sin modal y salidas hacia Blade corregidas.

Archivos:
- Creado: `app/Http/Responses/LogoutResponse.php`.
- Modificados: `FortifyServiceProvider.php`, `ProfileController.php`, `resources/views/layouts/site.blade.php`, CSS `header.css` y `site.css`.
- Layouts: `AuthCardLayout.vue`, `AuthSimpleLayout.vue`, `AuthSplitLayout.vue`.
- Pruebas: `AuthenticationTest.php`, `ProfileUpdateTest.php`, `StoreBuildsTest.php`.
- Ningún archivo borrado.

Pasaron `verify.sh types`, `check`, `test` y `build`: **190 pruebas PHP y 40 JavaScript**. Pint pasó sobre los archivos PHP afectados.

Capturas:
- `/tmp/r23-inicio-1440-encabezado.png`
- `/tmp/r23-inicio-1440-pie.png`
- `/tmp/r23-inicio-390-encabezado.png`
- `/tmp/r23-inicio-390-pie.png`
- `/tmp/r23-inicio-390-menu.png`

ZIP regenerado y validado: [app-20261105.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261105.zip).

Sin migraciones, cambios a datos de desarrollo ni commits. Nada pendiente.
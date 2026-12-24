# Encargo R23: acceso del personal discreto y cierre de sesión sin modal

## Contexto
El sitio ya está en producción. El dueño reporta dos cosas:
1. **El botón "ENTRAR" del encabezado público es muy grande.** El portal es solo para el personal, no para el público.
2. **Al cerrar sesión en el portal, el sitio público aparece dentro de un modal**, encima del portal, como el modal de
   error de Inertia. La causa: el logout se hace con una visita de Inertia y el servidor redirige a `/`, que es Blade
   (no Inertia), así que Inertia muestra esa respuesta en su modal de error.

## Cambios
1. **Encabezado público** (las vistas Blade del sitio, `resources/views/site/...`):
   - quita el botón "ENTRAR" en escritorio y en el menú móvil;
   - el diseño del encabezado no cambia en lo demás; reacomoda solo lo necesario para que no quede un hueco.
2. **Pie de página público:** agrega un enlace discreto "Acceso del personal" a la ruta de login.
   - Texto pequeño, con el color secundario del pie, y que suba al rojo de la marca al pasar el cursor.
   - Debe seguir el lenguaje HUD del sitio (ver `CLAUDE.md`, identidad gamer obligatoria). No rediseñes el pie.
   - Si la sesión está iniciada, el enlace dice "Ir al portal" y lleva al panel.
3. **Cierre de sesión sin modal:**
   - Respuesta de logout propia (Fortify `LogoutResponse` u otra forma equivalente):
     - si la petición trae `X-Inertia`, responde `Inertia::location(url('/'))`, para que el navegador haga una carga
       completa;
     - si no, redirige a `/` como hoy.
   - Revisa en el portal (Vue) **todos** los enlaces o redirecciones que llevan a páginas Blade del sitio público, por
     ejemplo "Ver sitio público", y que ninguno abra el modal. Deben ser `<a>` normales o usar `Inertia::location`.
   - Revisa también las redirecciones del servidor desde controladores Inertia hacia rutas Blade.
4. **Pruebas:**
   - logout con `X-Inertia` responde 409 con `X-Inertia-Location`;
   - logout sin `X-Inertia` redirige a `/`;
   - el encabezado público ya no muestra "Entrar";
   - el pie muestra "Acceso del personal" a invitados e "Ir al portal" con la sesión iniciada.
   - Ajusta las pruebas existentes que buscaban el botón del encabezado.
5. **Capturas** con `playwright-cli` (o Edge headless) a 1440 y a 390 de ancho: encabezado y pie del inicio. Guárdalas
   en `/tmp` y reporta sus rutas. No las guardes en el repo.
6. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No toques nada más del diseño, ni la base de desarrollo (sin migraciones ni comandos `catalogo:*` o `equipos:*`).
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados, las rutas de las capturas y el nombre del zip.

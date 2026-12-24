# Encargo R21b: terminar R21 (se interrumpió)

## Qué pasó
- La ronda R21 (`.delegate/r21-hosting.md`, léelo completo) **se cortó porque se cerró la sesión**. Estaba corriendo
  `herramientas/empaquetar.sh`, que salió con código 1 a los 15 s. `/tmp/r21-empaque.log` puede ya no existir.
- Tu bitácora (`.delegate/r21-hosting.log`) dice que **la prueba en MySQL 8 pasó**: 21 tablas con conteos iguales.
- Ya existen:
  - `app/Console/Commands/MigrateDataToMysql.php`, `tests/Feature/MigrateDataTest.php` y
    `herramientas/empaquetar.sh`;
  - los cambios en `routes/console.php`, `EnrichIcecat.php`, `Icecat.php` y `PendingSpecs`;
  - banners `show_text` (migración `2026_11_04_000007`, aún **no corrida en desarrollo**), `BannerRequest` y
    `DEPLOY.md`.

## Haz
1. Revisa lo que quedó a medias contra el encargo R21 y completa lo que falte (secciones 1 a 6).
2. **`herramientas/empaquetar.sh`:**
   - corre hasta que genere los dos zip en `herramientas/paquetes/` (o `paquetes/` de la raíz, pero que esté en
     `.gitignore`);
   - después de empacar, el entorno local debe seguir funcionando: `vendor` con dependencias de desarrollo y tests
     verdes;
   - revisa que el zip de la app no traiga `.env`, `node_modules`, `tests`, bases SQLite, `public/uploads` ni la
     caché de Icecat;
   - revisa que el zip de datos traiga la base respaldada, `public/uploads` (1,962 archivos) y `storage/app/icecat`.
3. Si ya no está el contenedor MySQL, **vuelve a probar una vez** en un `mysql:8.0` temporal: migraciones y
   `datos:migrar-mysql` con una copia de la base. Bórralo al terminar.
4. `bash .delegate/verify.sh types`, `check`, `test` y `build`.

## IMPORTANTE
- No corras migraciones sobre `database/database.sqlite`: la del banner la corro yo.
- No ejecutes `catalogo:*` ni `equipos:*` sin `--simular` sobre la base de desarrollo.
- Nada de secretos en archivos del repo. No toques el diseño del sitio. No hagas commit.

## Terminado cuando
Los dos zip existen y están comprobados, todo pasa, y reportas tamaños, archivos cambiados, migraciones ajustadas
para MySQL y los pasos pendientes para el dueño.

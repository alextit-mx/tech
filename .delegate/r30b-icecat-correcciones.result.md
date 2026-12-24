Corregidos los reintentos de fotos y la conservación de fuentes distintas de Icecat. Cambiaron cinco archivos; ninguno creado o borrado.

- Pasaron **240 pruebas PHP, 2,815 aserciones**, 69 pruebas JS, Pint, Wayfinder, types, check y build.
- Simulación: **14/15 encontrados**, todos por GTIN. Tres ejemplos completos y coincidencias dudosas en [docs/r30.md](/home/tit/Projects/techcomputer/sistema/docs/r30.md).
- ZIP: [app-20261109.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261109.zip), 20.75 MiB.

**Pendiente:** aplicar la corrección de `verify.sh`: `.delegate` está montado en solo lectura. El [parche probado](/tmp/r30b-verify.patch) también quedó documentado en R30.

Sin migraciones ni commits. SHA-256 final de la base de desarrollo, sin cambios:
`8f32c1ed1066139af0a933769ba68c88cd70cffbc6c8a0adf00d00c7f1b409a1`
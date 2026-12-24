Corregido. La causa era la búsqueda combinatoria sin tope global: evaluaba toda la colección antes de tomar ocho candidatos y repetía ramas e intentos sin controlar tiempo ni trabajo acumulado.

Ahora comparte **20,000 evaluaciones y 5 segundos por armado**, también en el endpoint. Precarga catálogo y fichas una vez, descarta intentos con slots vacíos y devuelve «no disponible» con el motivo al alcanzar un límite. El comando incluye `--simular` y muestra avance, resultado y tiempo.

La simulación en desarrollo terminó en **1.11 s**, sin guardar: cinco presets alcanzaron el límite; oficina encontró armado.

Archivos modificados:

- [BuildSuggester.php](/home/tit/Projects/techcomputer/sistema/app/Support/BuildSuggester.php)
- [SuggestBuilds.php](/home/tit/Projects/techcomputer/sistema/app/Console/Commands/SuggestBuilds.php)
- [LogoSetting.vue](/home/tit/Projects/techcomputer/sistema/resources/js/components/LogoSetting.vue): blanco y negro fijos, con etiquetas visibles.
- [StoreBuildsTest.php](/home/tit/Projects/techcomputer/sistema/tests/Feature/StoreBuildsTest.php): límites, simulación sin escrituras, cientos de productos sin ficha y los 24 pares de uso/presupuesto.

Pasaron `verify.sh types`, `check`, `test` y `build`, además de Pint: **156 pruebas PHP y 34 JS**.

Sin archivos creados o borrados ni pendientes. No modifiqué R19, las reglas de compatibilidad ni la base de desarrollo. Sin commits.
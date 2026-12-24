Implementé el alcance completo, fichas genéricas, prioridad, reintentos de fotos desde caché y avance visible. El cron conserva su horario y límite.

Archivos modificados: `EnrichIcecat.php`, `Icecat.php`, `IcecatSpecs.php`, `Product.php`, `PendingSpecs.vue` e `IcecatTest.php`. Creé [docs/r30.md](/home/tit/Projects/techcomputer/sistema/docs/r30.md) con el detalle. No borré archivos ni hice commits.

- Pasaron TypeScript, lint/formato frontend y 69 pruebas JavaScript.
- La base original conserva exactamente su SHA-256.
- WebP: promedio **117.32 KiB**; unas **401 MiB–2.35 GiB** para 3,500 fichas con 1–6 fotos.

**Quedó bloqueado por Docker no disponible en WSL:** PHPUnit, Pint, build, simulación real y regeneración del zip. La copia temporal está preparada, pero todavía no hay resultados reales, tres ejemplos ni evaluación de coincidencias dudosas. **No se generó un zip nuevo; el encargo aún no cumple el criterio de terminado.**
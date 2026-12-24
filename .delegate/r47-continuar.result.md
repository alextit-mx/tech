Quedó restaurada la animación como en `HEAD`: armado, brillo, movimiento, dispersión y colores. Se corrigieron la espera de `load`/`idle` y la pausa al salir del hero.

- Modificados: `emblem.js`, `emblem-bloom.js`, `pages/home.js`, `site-performance.css` y [auditoría SEO](/home/tit/Projects/techcomputer/sistema/docs/seo-auditoria.md:771).
- Creado: [home-emblem.spec.ts](/home/tit/Projects/techcomputer/sistema/tests/e2e/home-emblem.spec.ts). Sin borrados.
- Pasan: 294 pruebas PHP, 149 JS, 12 Playwright, Pint, tipos y build.
- Evidencia: 252 capturas en [/tmp/r47/](/tmp/r47/README.md). LCP: 1.776 s; CLS: 0; TBT mediano: 2.446 → 6.657 s. Costo documentado.

`check` solo señala formato pendiente en `assistant-fab.css`, `assistant.css` y `docs/r48-asistente.md`, del trabajo paralelo. Los dejé intactos.

Sin tocar armador ni base de desarrollo; sin commit. Pendiente tras desplegar: confirmar en el dispositivo afectado.
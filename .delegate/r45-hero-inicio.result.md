Agregué CSS crítico que oculta las diapositivas inactivas desde el HTML, incluso si sus hijos fuerzan visibilidad. Conserva geometría, diseño y partículas.

- Modificados: [home.blade.php](/home/tit/Projects/techcomputer/sistema/resources/views/site/pages/home.blade.php) y [auditoría R45](/home/tit/Projects/techcomputer/sistema/docs/seo-auditoria.md:724).
- Creado: [home-slider.spec.ts](/home/tit/Projects/techcomputer/sistema/tests/e2e/home-slider.spec.ts). Ningún archivo borrado.
- Pasan `types`, `check`, `test`, `build`, Pint y seis pruebas Playwright: 275 PHP y 149 JS.
- CLS **0 → 0**; LCP **1.705 → 1.705 s**; TBT **2192 → 2096 ms**.
- Capturas en `/tmp/r45/`: 48 imágenes de carga y comparación [antes](/tmp/r45/before-early-switch.png) / [después](/tmp/r45/after-early-switch.png).

**Pendiente:** confirmar el caso exacto de producción. Reproduje el encimado al cambiar durante el primer armado; la carga ATS sin interacción no lo mostró localmente. La base de desarrollo quedó intacta. Sin commit.
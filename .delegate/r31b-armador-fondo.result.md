Polvo eliminado; telón HUD y rejilla integrados en una llamada. Corregidas las pestañas, avance, conteos y botón móvil.

Medición con CPU 4× y SwiftShader:

| Escenario | p95 antes → después | Llamadas |
|---|---:|---:|
| 390, reposo vacío | 37.8 → 32.0 ms | 16 → 16 |
| 390, cargar base | 258.0 → 215.8 ms | 16–116 → 16–116 |
| 1440, reposo vacío | 964.6 → 901.1 ms | 23 → 23 |
| 1440, cargar base | 8007.3 → 7775.5 ms | 23–187 → 23–187 |

Pasan tipos, check, build, Pint, **92 pruebas JS**, **240 PHP / 2815 aserciones** y 20 comprobaciones en navegador.

Modificados en `resources/js/builder/`: `scene.ts`, `BuildLab.vue`, `builder.css`, `navigation.ts` y `navigation.test.ts`. Creado [docs/r31b.md](/home/tit/Projects/techcomputer/sistema/docs/r31b.md). Sin borrados ni commits; base intacta.

- [23 capturas antes/después](/tmp/r31b-capturas/)
- [ZIP regenerado: app-20261110.zip, 20.77 MiB](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261110.zip)

**Pendiente:** confirmar el margen de +1 ms con giro automático móvil: una corrida adicional dio +9.1 ms. Con encuadre fijo, la mediana de tres ventanas mejoró de 92.0 a 90.9 ms. Todos los resultados están documentados.
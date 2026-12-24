R31 completada: cola de llegadas, cancelación, navegación móvil, paginación y dock verificados.

Pasaron **types, check, build y Pint**. Pruebas: **240 PHP, 2,815 aserciones y 86 JS**.

Medición a 390 px, CPU 4×, durante la coreografía:

| Escenario | Cuadros >50 ms antes → después | p95 antes → después |
|---|---:|---:|
| Base | 14 → 21 | 1098 → 154.7 ms |
| `?b=` con ocho piezas | 6 → 1 | 2617 → 105.2 ms |

La base dibuja más cuadros, aunque aumenta el conteo absoluto sobre 50 ms. **Persiste una preparación inicial de unos 4.3 segundos en SwiftShader**. La metodología y los tiempos completos están en [docs/r31.md](/home/tit/Projects/techcomputer/sistema/docs/r31.md).

Modificados: `BuildLab.vue`, `builder.css`, `scene.ts`, `sfx.ts` y formato de una tabla de `docs/r30.md`. Creados: `navigation.ts`, `navigation.test.ts`, `queue.ts`, `queue.test.ts` y `docs/r31.md`. Sin archivos borrados del proyecto.

Las **siete capturas** están en [/tmp/r31-capturas/](/tmp/r31-capturas/); sus rutas individuales constan en el informe.

Zip regenerado y comprobado: [app-20261110.zip](/home/tit/Projects/techcomputer/herramientas/paquetes/app-20261110.zip), **20.76 MiB**.

Base original intacta; sin commits, navegadores ni servidores de esta ronda abiertos. **Memoria libre final: 2,762 MB**.
# Encargo R31: Arma tu PC, fluidez al cargar armados y panel móvil

## Qué reporta el dueño
1. Al cargar un armado o una base avanzada, **la animación se traba**: parece que todo intenta animarse al mismo
   tiempo y falla. Pasa con:
   - un equipo armado (`?b=` o lo guardado en el navegador, en `restore()`);
   - una base recomendada (`applyPreset`).
2. En celular, las **pestañas de componentes** deberían irse animando y recorriendo solas conforme avanza el armado,
   para que siempre se vea el componente activo.
3. En celular **nunca puede finalizar**: al desplazarse hacia abajo siguen apareciendo productos (la lista de la pieza
   es muy larga) y se siente como un scroll infinito. No encuentra cómo terminar.
4. En celular, lo que queda **arriba** (escena 3D, medidores, precio, avance) debe acomodarse mejor, como un **panel
   gamer** ordenado.

## Lee primero
- `resources/js/builder/BuildLab.vue`:
  - `equip`, `later`, `applyPreset` (llegadas cada 260 ms, cuando cada animación dura unos 1900 ms);
  - `restore` (`equip(part, false)` en bucle), `select`, `finale`.
- `resources/js/builder/scene.ts` (`setPart`, animación de llegada, `focus`, `celebrate`, `lowPower`), `sfx.ts` y
  `builder.css`.
- `resources/views/site/builder.blade.php`.
- Skills de diseño, según `CLAUDE.md` (identidad gamer HUD obligatoria: vidrio oscuro, esquinas cortadas, rojo #E30613
  con brillo, Chakra Petch):
  - `taste-skill`, en su modo de pantallas de app;
  - `ui-ux-pro-max`;
  - `web-design-guidelines`;
  - `playwright-cli`.

## Cambios
1. **Fluidez al cargar varias piezas:**
   - **Separa estado y animación.** El estado (`build`) se aplica de una vez, en un solo cambio reactivo. Así la
     compatibilidad, las tarjetas y los totales se recalculan una vez y no siete. La escena recibe las piezas en una
     cola.
   - **Cola de llegadas en la escena:** una coreografía de "armado rápido" para lotes. Cada pieza hace una llegada
     corta (de 350 a 500 ms) con un máximo de 2 animaciones a la vez. Sin partículas ni impacto pesado por pieza:
     solo un destello final al completar el lote. La cámara se mueve una sola vez al terminar y el sonido se limita
     (no 7 `equip` encimados).
   - **Precarga y compila** (`renderer.compile` o lo equivalente) los modelos y materiales del lote antes de empezar la
     coreografía, para que no haya tirones por compilar shaders a la mitad.
   - `restore()` (armado compartido o guardado) usa el mismo lote. Al abrir un equipo armado debe verse armarse rápido
     y fluido, o aparecer ya armado si `prefers-reduced-motion` o `lowPower`.
   - "Desde cero", "Vaciar" y una base nueva a mitad del lote cancelan la cola sin dejar piezas a medias.
   - Las llegadas una por una (el usuario elige una pieza) se quedan como hoy.
   - **Mide antes y después** con Playwright a 390 px y con CPU limitada 4x (CDP
     `Emulation.setCPUThrottlingRate`): carga de una base, y de `?b=` con 8 piezas. Reporta los cuadros de más de
     50 ms y el p95 del tiempo por cuadro durante la coreografía.
2. **Pestañas de componentes en celular:**
   - la tira horizontal se recorre sola con desplazamiento suave para dejar centrada la pestaña activa, al elegir una
     pieza, en el avance automático y en las llegadas de un lote;
   - cada pestaña completada se anima (marca de listo y brillo breve) y una barra de avance de la tira se llena
     conforme se completa el armado;
   - todo respeta `prefers-reduced-motion`.
3. **Terminar el armado en celular, sin scroll infinito:**
   - **Barra fija inferior** (un dock HUD) siempre visible mientras se arma, con: total, avance ("6 de 8 piezas"),
     el estado de compatibilidad y el botón principal. El botón dice "Siguiente: Memoria RAM", que salta a la
     siguiente pieza que falta, o "Finalizar armado" cuando ya se puede cotizar (`canQuote`), que llama a `finale()`.
     No debe tapar contenido (reserva su espacio) y respeta `env(safe-area-inset-bottom)`.
   - **La lista de cada pieza** muestra las primeras 12 tarjetas y un botón "Ver más (N restantes)". Al cambiar de
     pieza o buscar, vuelve a 12. La búsqueda y los filtros siguen funcionando sobre la lista completa.
   - En escritorio, solo si mejora sin romper el diseño actual. Si no, déjalo como está.
4. **Panel superior en celular, tipo panel gamer:**
   - reordena la escena 3D, los medidores (consumo, compatibilidad, rendimiento), el precio y el nombre del armado
     en un panel HUD compacto y ordenado: escena con altura contenida y los datos en una rejilla de módulos de vidrio
     con esquinas cortadas;
   - al bajar a la lista, el panel se compacta en una barra mínima (o se apoya en el dock) para dejar espacio a las
     tarjetas;
   - sin cambiar el lenguaje visual existente, solo extenderlo.
5. **Pruebas:**
   - unitarias de la cola de llegadas y la cancelación (por ejemplo, en un módulo puro `resources/js/builder/queue.ts`);
   - unitarias de "Ver más" y del botón del dock (siguiente pieza o finalizar).
6. **Capturas** con `playwright-cli`, guardadas en `/tmp/r31-capturas/`:
   - a 390 px: el inicio del armado, una base cargada a la mitad de la coreografía, una lista con "Ver más", el dock
     con "Siguiente…" y con "Finalizar armado", y las pestañas centradas en una pieza intermedia;
   - a 1440 px: el armador sin regresiones.
   - Usa una base temporal si hace falta datos, **nunca** `database/database.sqlite` en escritura.
7. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- Mantén la experiencia de escritorio, la portada y el resto del sitio sin cambios.
- No hay cambios de servidor salvo que sean imprescindibles; sin migraciones.
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan. Reporta los conteos reales de pruebas PHP y JS.
- Reportas:
  - la medición antes y después (cuadros de más de 50 ms y p95);
  - los archivos cambiados;
  - las rutas de las capturas;
  - el nombre del zip.

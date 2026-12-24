# Encargo R31b: Arma tu PC, fondo premium en lugar de las partículas

## Qué reporta el dueño
El fondo de partículas de la escena 3D se ve pobre: son cuadritos, y cuando uno pasa cerca de la cámara se ve un
**cuadro gris**. Quiere otro fondo "más premium, más pro", que no fuerce el diseño, no se vea mal y **no haga más
lenta la escena 3D**.

Causa: `resources/js/builder/scene.ts`, el polvo (`this.dust`, cerca de la línea 1090):
- es un `THREE.Points` con `PointsMaterial` sin textura (puntos cuadrados) y tamaño con atenuación;
- una cuarta parte está dentro del volumen de la escena y pasa junto a la cámara.

## Lee primero
- `resources/js/builder/scene.ts`: fondo (`scene.background`), niebla `FogExp2`, luces, piso o plataforma si
  existe, `dust`, `lowPower`, `reduced` y el ciclo de animación.
- `resources/js/builder/builder.css`, y `docs/r31.md` si ya existe (lo que cambió R31 en la escena y su medición).
- Skills de diseño, según `CLAUDE.md`. La identidad gamer HUD es obligatoria: vidrio oscuro, rojo #E30613 con
  brillo, Chakra Petch. No inventes una dirección nueva.

## Cambios
1. **Quita el polvo de partículas** (`dust`) y su animación.
2. **Fondo "estudio HUD"**, sobrio y premium, con muy poco costo:
   - **Telón:** un solo shader de fondo (esfera grande o cuadro de fondo, una llamada de dibujo):
     - degradado vertical de negro a carbón;
     - un **resplandor radial suave** rojo detrás del equipo (intensidad baja; que el equipo destaque, no el fondo);
     - viñeta;
     - un ruido o tramado muy fino para que el degradado no haga bandas.
   - **Piso:** una plataforma o rejilla que se desvanece con la distancia. Shader de líneas con antialias (`fwidth`) y
     brillo tenue, integrado con la niebla. Si ya hay un piso, mejóralo en lugar de duplicarlo.
     - Un anillo de luz bajo el equipo puede pulsar al llegar una pieza y en el final (`celebrate`), con poca
       intensidad.
   - **Opcional, solo si suma:** un *bokeh* lejano de máximo 60 sprites **redondos**, con alfa suave, siempre detrás
     del equipo (lejos de la cámara: ninguno puede cruzarla), con movimiento muy lento.
   - Sin posprocesado nuevo, sin texturas grandes y sin geometrías pesadas.
3. **Modos:**
   - con `lowPower`, solo el telón y el piso, sin animación;
   - con `prefers-reduced-motion`, todo estático;
   - sin WebGL, el respaldo actual sin cambios.
4. **Emblema del final:** si sus puntos también se ven cuadrados, hazlos redondos con un sprite suave, sin cambiar su
   forma ni su coreografía.
5. **Rendimiento:**
   - mide con Playwright a 390 y a 1440 px y con CPU limitada 4x (CDP `Emulation.setCPUThrottlingRate`), antes y
     después, durante 10 s de escena en reposo y durante la carga de una base;
   - reporta el p95 del tiempo por cuadro y las llamadas de dibujo (`renderer.info.render.calls`);
   - **no debe empeorar** (p95 a lo más +1 ms).
6. **Capturas** en `/tmp/r31b-capturas/`, antes y después:
   - a 1440 y 390 px: la escena vacía, con un armado completo y en el final;
   - un acercamiento donde antes se veía el cuadro gris.

## También: correcciones de R31 en celular (vistas en `/tmp/r31-capturas/`)
1. **Pestañas desincronizadas.** En `05-dock-finalizar-390.png`:
   - la pestaña resaltada y centrada es **Procesador**, pero la sección activa es **Tarjeta de video**;
   - la pestaña activa siempre debe ser la de la sección visible, también después de un lote, de `restore()` y de
     "Quitar".
2. **Barra de avance de la tira.** Con 8 de 8 piezas muestra cerca del 35 %. Debe reflejar el avance del armado: llena
   al completarlo.
3. **Caja vacía al inicio de la tira.** En `01`, `04`, `05` y `06` aparece a la izquierda un recuadro con borde y sin
   contenido. Quítalo; usa `scroll-padding` o márgenes para poder centrar la primera pestaña sin un elemento visible.
4. **Conteos que no coinciden.** El panel dice "Faltan 7" y el dock "0 de 8 piezas". Usa una sola regla en los dos
   lugares; el enfriamiento es opcional cuando aplica.
5. **Botón del dock cuando falta la pieza activa.** Si la sección visible es justo la pieza que falta, dice
   "Siguiente: Procesador" estando en Procesador. En ese caso debe decir "Elige procesador ↓" y bajar a la lista. Si
   falta otra, "Siguiente: …" como hoy.
6. Agrega o ajusta las pruebas de `navigation.ts` para los puntos 1, 2, 4 y 5. Repite las capturas `05` y `06`, y una
   de la tira al inicio.

## IMPORTANTE
- Mantén intactos la cámara, las piezas, las animaciones de llegada (incluida la cola de R31), el panel y el resto del
  sitio. La portada con su emblema de partículas no se toca.
- No escribas en la base de desarrollo. Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan, con los conteos reales.
- Reportas la medición antes y después, las llamadas de dibujo, los archivos cambiados y las rutas de las capturas.
- Regeneras el zip con `bash herramientas/empaquetar.sh --solo-app` y das su nombre.

# Encargo R24: secuencia de armado en el hero y autoplay sin pausas

## Contexto
Lo pide el dueño para la página de inicio:
1. Los sliders no deben detenerse al pasar el mouse.
2. Si se cambia de slide a mano, la reproducción automática no debe cancelarse.
3. En el primer slider (el hero con el emblema de partículas y los modos ATS/RGB/Frost/Amber) quiere **más animación,
   tipo ir agregando componentes**, como estaba al principio ("Procesador listo", "Memoria RAM lista"…), y que **cada
   modo tenga su propia secuencia, distinta**, para que sea más vistoso.

Hoy las filas `.post .row` de `resources/views/site/pages/home.blade.php` ya no se ven en el hero: solo queda la fila
"Tu próxima PC" con la barra. Averigua por qué (CSS o JS de rondas anteriores) y recupéralas dentro de la nueva
secuencia.

## Cambios
1. **Autoplay de todos los carruseles del sitio.** El módulo es compartido, así que aplica en inicio y en tienda.
   - Quita la pausa al pasar el mouse y al enfocar.
   - Al cambiar a mano (flechas, puntos, pestañas de modo, arrastre), el autoplay sigue: el temporizador se reinicia
     desde el slide elegido.
   - Se conserva el botón **Pausar/Reproducir**: es la única forma de detenerlo. Si el usuario pausó, sigue en pausa
     aunque navegue a mano hasta que pulse Reproducir.
   - Se conservan la pausa cuando la pestaña del navegador no está visible y el respeto a `prefers-reduced-motion`.
2. **Secuencia de armado en el hero**, distinta por modo. Al entrar a cada slide, sus filas aparecen una por una:
   - la pieza entra con un barrido o escaneo, con el estado "instalando…";
   - pasa a su estado final con una palomita y el brillo rojo de la marca;
   - la barra y el porcentaje suben un tramo por pieza;
   - al terminar, la última fila llega a **100 %** con un destello;
   - se sostiene unos 2–3 s y luego pasa al siguiente modo. El tiempo del autoplay del hero se ajusta a la duración de
     la secuencia.
   - Con un ícono pequeño de lucide por pieza (como los demás íconos del sitio).

   Contenido propuesto (respeta el género: listo/lista):

   | Modo | Piezas, en orden | Fila final |
   |---|---|---|
   | ATS · Gamer | Procesador listo · Tarjeta de video lista · Memoria RAM lista · Almacenamiento NVMe listo | Tu próxima PC 100 % |
   | RGB · Bestia | Iluminación sincronizada · Ventiladores 3 × 120 mm · Controlador ARGB conectado · Modo armado en línea | Modo RGB 100 % |
   | Frost · Creador | Núcleos 16 · Memoria 64 GB · Enfriamiento líquido · Render acelerado | Estación lista 100 % |
   | Amber · Servicio | Diagnóstico completo · Temperaturas en rango · Limpieza hecha · Tu equipo en buenas manos | Servicio 100 % |

   - **Diseño:** lenguaje HUD de la casa, el de Arma tu PC: vidrio oscuro, esquinas cortadas, rojo #E30613 con
     brillo y etiquetas Chakra Petch. Cada modo usa su color de tema actual (`resources/css/modes.css`). Lee
     `CLAUDE.md` (identidad gamer obligatoria). No elijas direcciones nuevas de taste-skill. El emblema de
     partículas, los títulos y los botones no cambian.
   - **No debe empujar el contenido:** reserva la altura, sin saltos de diseño. Cabe a 1440 y a 390 de ancho sin
     tapar el título ni los botones.
   - **Accesibilidad:** el `aria-label` del bloque resume el estado final. Las filas animadas no se leen una por una
     (sin `aria-live`). Con `prefers-reduced-motion` se muestra directo el estado final, sin animación.
   - **Rendimiento:** CSS o Web Animations. Usa GSAP solo si ya está en el paquete del inicio. Nada que agrande mucho
     el JS del inicio.
3. **Pruebas:** ajusta las existentes que revisaban la pausa con el mouse (por ejemplo `StorefrontMotionTest`) y
   agrega las que hagan falta: el autoplay no se cancela al navegar a mano y cada modo tiene su secuencia.
4. **Capturas** con `playwright-cli`: el hero a 1440 y a 390, en tres momentos de la secuencia (inicio, a la mitad y
   al 100 %), en ATS y en otro modo. Guárdalas en `/tmp` y reporta sus rutas.
5. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No toques otras secciones del diseño ni la base de desarrollo (sin migraciones ni comandos `catalogo:*` o
  `equipos:*`).
- Nada de secretos en el repo. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados, las rutas de las capturas y el nombre del zip.

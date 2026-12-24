# Encargo R24b: la galería en pantalla completa no debe avanzar sola

## Qué falla
En R24 se quitó `autoplay.block("lightbox", …)` de `sistema/resources/js/site/gallery.js` junto con el método `block`
de `createAutoplay` (`resources/js/site/carousel.js`). Ahora, con la foto del producto abierta en pantalla completa
(el `dialog` `[data-lightbox]`), el autoplay de la galería sigue corriendo. `show()` cambia `big.src` cada 4.5 s,
incluso con el zoom activo (`is-zoomed`), y la foto cambia sola mientras el cliente la revisa.

Lo que pidió el dueño era quitar la pausa **al pasar el mouse** y que **navegar a mano** no cancele el autoplay. La
pantalla completa es otro caso: es un modal donde la persona está viendo una foto, y ahí sí debe detenerse.

## Corrección
1. Mientras el lightbox esté abierto, el autoplay de la galería se detiene. Al cerrarlo, se reanuda (salvo que la
   persona haya pulsado Pausar). Puedes volver a exponer una pausa programática en `createAutoplay`, por ejemplo
   `hold(reason, on)`, sin que vuelvan las pausas por mouse ni por foco.
2. Las flechas y el teclado dentro del lightbox siguen cambiando de foto, pero sin reiniciar el autoplay mientras
   esté abierto.
3. Lo demás de R24 queda igual: sin pausa por mouse ni por foco, y la navegación manual reinicia el temporizador.
4. **Prueba** (en `carousel.test.ts` o una nueva para la galería): con el lightbox abierto, el autoplay no avanza; al
   cerrarlo, vuelve a avanzar.
5. **Regenera el zip** con `bash herramientas/empaquetar.sh --solo-app`.

## IMPORTANTE
- No toques el diseño ni la base de desarrollo. Nada de secretos. No hagas commit.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan.
- Reportas los archivos cambiados.

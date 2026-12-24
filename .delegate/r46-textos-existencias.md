# Encargo R46: textos de existencias más formales en la tienda

## Objetivo
El dueño pide que los textos de disponibilidad de la tienda en línea se vean formales. Hoy salen como
"EN EL LOCAL" y "EN 24 H" (en mayúsculas por el estilo `.silk`), "Llega mañana", "Local o en 24 h", etc.

## Cambios (texto exacto)
| Archivo | Hoy | Nuevo |
|---|---|---|
| `resources/views/site/shop/product.blade.php` | `En el local` | `Existencia en tienda` |
| `resources/views/site/shop/product.blade.php` | `En 24 h` | `Disponible en 24 horas` |
| `app/Models/Product.php` → `stockLabel()` | `Llega mañana` | `Disponible en 24 horas` |
| `resources/views/site/shop/category.blade.php` y `search.blade.php` (filtro `manana`) | `Local o en 24 h` | `Disponible en tienda o en 24 horas` |
| `resources/views/site/pages/home.blade.php` (rail `inmediata`) | `02 / En el local · listo para llevar` | `02 / Existencia en tienda · entrega inmediata` |
| `resources/views/site/pages/home.blade.php` | `06 / Soporte en el local` | `06 / Soporte técnico en tienda` |
| `resources/views/site/partials/trust.blade.php` | `Inmediata o en 24 h` | `Inmediata o en 24 horas` |

Busca además (`grep -ri`) en `resources/` y `app/` otros textos visibles al cliente con "Llega mañana", "en el local",
"en 24 h" o "24h" (carrito, armador `resources/js/builder/*`, `/pc-gamer` si ya existe, JSON-LD no) y aplica el mismo
criterio. Si el texto nuevo no cabe en una etiqueta o pastilla (móvil 390 px), ajusta solo lo necesario para que no
se corte ni rompa la línea de forma fea; revisa con capturas 390 y 1440 de una ficha y una categoría.

Actualiza las pruebas que esperen los textos viejos.

## Terminado cuando
- `bash .delegate/verify.sh types`, `check`, `test` y `build` pasan. Capturas en `/tmp/r46/`.

## No hagas
- No cambies la lógica de existencias ni los parámetros de URL (`manana`, `inmediata`).
- No corras `verify.sh migrate` ni `all`; no escribas en la base de desarrollo. No hagas commit. No edites `.delegate/`.

# R48 · Asistente con IA en el sitio (OpenAI)

Chat público para buscar en el catálogo, sugerir PC gamer, crear cotizaciones con folio y PDF y ofrecer WhatsApp.

## Cómo funciona

- **Botón flotante "Asistente IA"** en todas las páginas del sitio público, excepto Arma tu PC (tiene su propia
  interfaz). El JS y el CSS del chat se descargan solo al abrirlo; no afecta la primera carga.
- **Servidor:** `ChatAssistant` (`app/Services/Assistant`) llama a la API de Chat Completions de OpenAI con
  herramientas. El modelo no inventa datos: `AssistantTools` responde desde la base:
    - `buscar_productos`: `ProductSearch` sobre productos publicados de categorías visibles;
    - `ver_producto`: descripción, especificaciones, garantía en meses, precio y disponibilidad;
    - `equipos_armados`: equipos publicados (`Build::live()`) y PCs armadas;
    - `sugerir_armado`: `BuildSuggester` por uso y nivel (mismas reglas del armador);
    - `crear_cotizacion`: valida nombre y WhatsApp a 10 dígitos, ids del catálogo y, si hay piezas del configurador,
      la compatibilidad con `BuildValidator`. Usa `QuoteService::createFromCart` con origen `assistant`
      ("Asistente en línea" en el portal), así que el precio sale de la base y el PDF es el mismo de siempre.
- **Historial** en la sesión del visitante (textos y una memoria corta de productos mostrados). Se puede reiniciar.
- **Precios** con IVA, igual que la tienda; un producto con precio oculto aparece como "precio por cotizar".

## Protecciones de costo y abuso

- Límite de gasto diario estimado (`ASSISTANT_DAILY_BUDGET_USD`, US$3 por defecto). Al llegar, el chat ofrece
  WhatsApp. El gasto se calcula con los tokens que reporta OpenAI y los precios de `OPENAI_PRICE_*`.
- Por visitante: 12 mensajes por minuto y 150 al día; mensajes de máximo 500 caracteres; hasta 3 cotizaciones por
  conversación; campo trampa contra bots; máximo 5 rondas de herramientas por mensaje.
- Sin key (`OPENAI_API_KEY` vacía) o con `ASSISTANT_ENABLED=false`, el botón no aparece.

## Activarlo en el servidor (dueño)

1. En platform.openai.com → **API keys**, crea una key para este sitio. En **Limits**, pon también un límite mensual
   de gasto como segunda protección.
2. Edita `~/techcomputer/.env` y agrega (la key **solo** ahí, nunca en el código ni en mensajes):
    ```
    OPENAI_API_KEY=sk-...
    OPENAI_MODEL=gpt-5-mini
    ASSISTANT_DAILY_BUDGET_USD=3
    ```
3. `php artisan optimize:clear && php artisan optimize`.
4. Verifica en OpenAI los precios del modelo elegido y, si cambian, ajusta `OPENAI_PRICE_INPUT` y
   `OPENAI_PRICE_OUTPUT` (dólares por millón de tokens). Si usas un modelo que no es de razonamiento, deja
   `OPENAI_REASONING_EFFORT=` vacío.

## Pruebas

`tests/Feature/AssistantTest.php` (OpenAI simulado con `Http::fake`): botón oculto sin key y fuera del armador,
búsqueda con tarjetas, cotización guardada con precios del catálogo, datos inválidos, armado incompatible, límite
diario y conteo de gasto, campo trampa, errores de OpenAI e historial.

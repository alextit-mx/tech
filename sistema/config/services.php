<?php

return [

    'icecat' => ['username' => env('ICECAT_USERNAME')],

    // Asistente del sitio. La key vive solo en el .env del servidor; sin key el chat no se muestra.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        // gpt-5-mini con razonamiento bajo: usa bien las herramientas y suena natural. nano es más barato pero se equivoca.
        'model' => env('OPENAI_MODEL', 'gpt-5-mini'),
        // Solo se envía a modelos de razonamiento (gpt-5*, o*). Vacío = no se envía.
        'reasoning_effort' => env('OPENAI_REASONING_EFFORT', 'low'),
        // Dólares por millón de tokens si el modelo no está en "models" (entrada en caché = 10 %).
        'price_input' => (float) env('OPENAI_PRICE_INPUT', 0.25),
        'price_output' => (float) env('OPENAI_PRICE_OUTPUT', 2.00),
        // Modelos que el dueño puede elegir en Configuración → Asistente, con su precio [entrada, salida] por millón.
        'models' => [
            'gpt-5-nano' => [0.05, 0.40],
            'gpt-5-mini' => [0.25, 2.00],
        ],
    ],

    'assistant' => [
        'enabled' => (bool) env('ASSISTANT_ENABLED', true),
        'daily_budget_usd' => (float) env('ASSISTANT_DAILY_BUDGET_USD', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Cobro en línea con Mercado Pago (Checkout Pro). Las claves van SOLO en el .env. Sin token, no hay botón de pago.
    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),   // «clave secreta» de Webhooks en el panel de MP
    ],

    // Cotización de envíos con Envia.com (varias paqueterías con una cuenta). Sin token, solo «recoger en tienda».
    'envia' => [
        'token' => env('ENVIA_API_TOKEN'),
        'sandbox' => (bool) env('ENVIA_SANDBOX', true),
        // Paqueterías a cotizar (los nombres exactos salen de GET queries.envia.com/carrier?country_code=MX).
        'carriers' => array_values(array_filter(array_map('trim', explode(',', (string) env('ENVIA_CARRIERS', 'estafeta,dhl,fedex,paquetexpress,redpack'))))),
        'max_options' => (int) env('ENVIA_MAX_OPTIONS', 6),
        'handling_fee' => (float) env('SHIPPING_HANDLING_FEE', 0),     // se suma a cada opción (empaque), con IVA
        'free_from' => env('SHIPPING_FREE_FROM') !== null ? (float) env('SHIPPING_FREE_FROM') : null, // envío gratis desde $
        'origin' => [
            'name' => env('SHIP_ORIGIN_NAME', 'Tech Computer'),
            'company' => env('SHIP_ORIGIN_COMPANY', 'Tech Computer'),
            'email' => env('SHIP_ORIGIN_EMAIL'),
            'phone' => env('SHIP_ORIGIN_PHONE'),
            'street' => env('SHIP_ORIGIN_STREET'),
            'number' => env('SHIP_ORIGIN_NUMBER'),
            'district' => env('SHIP_ORIGIN_DISTRICT'),
            'city' => env('SHIP_ORIGIN_CITY'),
            'state' => env('SHIP_ORIGIN_STATE'),         // código de 2 letras de Envia, p. ej. CX, NL, JA
            'postal_code' => env('SHIP_ORIGIN_POSTAL_CODE'),
        ],
        // Paquete por producto cuando el producto no tiene peso capturado.
        'default_weight_kg' => (float) env('SHIP_DEFAULT_WEIGHT_KG', 1.5),
        'box' => ['length' => 40, 'width' => 30, 'height' => 20],
    ],

    // API que consulta ARsystems para traer productos a sus cotizaciones (GET /api/ar/products).
    // Sin AR_API_TOKEN la API está apagada. El mismo token va en el .env de AR como TECHCOMPUTER_API_TOKEN.
    'arsystems' => [
        'token' => env('AR_API_TOKEN'),
        'share_cost' => (bool) env('AR_API_SHARE_COST', true),   // mandar el costo (sin IVA) y el % de ganancia
        'tax_rate' => (float) env('AR_API_TAX_RATE', 16),        // los precios de Tech llevan IVA; a AR van sin IVA
    ],

];

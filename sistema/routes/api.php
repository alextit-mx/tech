<?php

use App\Http\Controllers\Api\ArProductController;
use App\Http\Controllers\Api\MercadoPagoWebhookController;
use Illuminate\Support\Facades\Route;

/*
| API para ARsystems: busca productos de Tech Computer para sus cotizaciones.
| Autenticación: «Authorization: Bearer <AR_API_TOKEN>». Contrato en docs del proyecto de AR
| (docs/techcomputer-api.md).
*/
// Avisos de pago de Mercado Pago (configurar en su panel: https://<dominio>/api/webhooks/mercadopago).
Route::post('webhooks/mercadopago', MercadoPagoWebhookController::class)->middleware('throttle:240,1')->name('api.webhooks.mercadopago');

Route::prefix('ar')->middleware('throttle:120,1')->group(function () {
    Route::get('products', [ArProductController::class, 'index'])->name('api.ar.products');
    Route::get('products/{id}', [ArProductController::class, 'show'])->whereNumber('id')->name('api.ar.product');
});

<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.connections.sqlite.database') !== '/r43/database.sqlite') {
    throw new RuntimeException('Las pruebas solo pueden usar la base temporal /r43/database.sqlite.');
}
foreach (['1440x900', '1024x768', '820x1180'] as $viewport) {
    User::factory()->create(['name' => 'Dueña de prueba', 'email' => 'r55-'.$viewport.'@example.test', 'role' => 'owner']);
}
$user = User::factory()->create(['name' => 'Vendedor R43', 'email' => 'r43@example.test']);
$session = app(CashService::class)->open($user, ['opening_amount' => 500]);
// El producto también se publica para revisar las tarjetas del sitio en R50.
Product::factory()->create(['is_published' => true, 'sku' => 'R43-TEST', 'name' => 'Memoria sin conexión', 'price' => 116, 'stock' => 10, 'stock_24h' => 0]);

$customer = Customer::create(['name' => 'José Álvarez', 'phone' => '5555555544', 'email' => 'r44@example.test', 'rfc' => 'AALJ900101AB1']);
$quote = Quote::create(['folio' => 'COT-R44-TEST', 'customer_id' => $customer->id, 'user_id' => $user->id, 'source' => 'admin', 'status' => 'sent', 'valid_until' => today()->addDays(3), 'total' => 116, 'public_token' => Str::random(40)]);
$quote->items()->create(['description' => 'Partida de consulta', 'quantity' => 1, 'unit_price' => 116, 'unit_cost' => 50, 'line_total' => 116, 'sort' => 0]);
$sale = Sale::create(['folio' => 'VTA-R44-TEST', 'cash_session_id' => $session->id, 'customer_id' => $customer->id, 'user_id' => $user->id, 'status' => 'completed', 'subtotal' => 100, 'tax' => 16, 'total' => 116, 'public_token' => Str::random(40)]);
$sale->items()->create(['description' => 'Partida de consulta', 'quantity' => 1, 'unit_price' => 116, 'total' => 116, 'base' => 100, 'tax' => 16]);
$sale->payments()->create(['method' => 'cash', 'amount' => 116, 'received' => 116]);

if (env('R55_FIXTURES')) {
    $category = Category::factory()->create(['name' => 'Accesorios y componentes']);
    $brand = Brand::factory()->create(['name' => 'Tech Computer']);
    foreach (['SSD NVMe de 1 TB', 'Memoria DDR5 de 16 GB', 'Fuente modular de 750 W', 'Teclado mecánico compacto', 'Gabinete con ventiladores ARGB', 'Hub USB-C de 7 puertos', 'Disipador de torre', 'Cable DisplayPort de 2 m', 'Mouse inalámbrico', 'Monitor IPS de 24 pulgadas'] as $i => $name) {
        Product::factory()->create([
            'name' => $name, 'sku' => 'MUESTRA-'.($i + 1), 'category_id' => $category->id, 'brand_id' => $brand->id,
            'price' => 299 + $i * 170, 'cost' => 190 + $i * 120, 'stock' => $i % 4, 'stock_24h' => $i % 3, 'is_published' => false,
        ]);
    }
}

<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$root = dirname(__DIR__, 2);
$path = realpath($root.'/public'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($path && str_starts_with($path, $root.'/public/') && is_file($path)) {
    return false;
}
define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.connections.sqlite.database') !== '/r43/database.sqlite' || config('database.default') !== 'sqlite') {
    http_response_code(500);
    exit('El servidor de pruebas requiere la base temporal.');
}
$app->handleRequest(Request::capture());

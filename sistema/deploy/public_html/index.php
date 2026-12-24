<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Nombre de la carpeta de la aplicación, hermana de public_html.
const APP_DIRECTORY = 'techcomputer';

define('LARAVEL_START', microtime(true));

if (file_exists($maintenance = __DIR__.'/../'.APP_DIRECTORY.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../'.APP_DIRECTORY.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../'.APP_DIRECTORY.'/bootstrap/app.php';

$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());

<?php

use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

require_once __DIR__.'/../app/helpers.php';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // API para ARsystems (productos en sus cotizaciones). Sin sesión ni cookies; token en el .env.
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CanonicalHost::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Contador de vistas y clics de la publicidad: solo suma, no cambia nada de la persona.
        $middleware->validateCsrfTokens(except: ['publicidad/*/evento']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

$hostingPublicPath = dirname(__DIR__, 2).'/public_html';
$publicPathFile = dirname(__DIR__).'/.techcomputer-public-path';

if (is_file($publicPathFile)) {
    $configuredPublicPath = trim(file_get_contents($publicPathFile));

    if ($configuredPublicPath === '') {
        throw new RuntimeException('El archivo .techcomputer-public-path debe contener la ruta de la carpeta pública.');
    }

    $publicPath = str_starts_with($configuredPublicPath, '/')
        ? $configuredPublicPath
        : dirname(__DIR__).'/'.$configuredPublicPath;

    $app->usePublicPath(realpath($publicPath) ?: $publicPath);
} elseif (is_file($hostingPublicPath.'/.techcomputer-public')) {
    $app->usePublicPath($hostingPublicPath);
}

return $app;

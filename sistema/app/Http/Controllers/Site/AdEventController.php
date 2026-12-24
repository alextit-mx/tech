<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Cuenta vistas y clics de la publicidad (lo manda el navegador con sendBeacon).
 * No pide sesión ni token: solo suma 1 y los robots no cuentan.
 */
class AdEventController extends Controller
{
    public function __invoke(Request $request, Banner $banner): Response
    {
        $type = (string) $request->input('tipo');
        $bot = (bool) preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse/i', (string) $request->userAgent());

        if (! $bot && in_array($type, ['vista', 'clic'], true)) {
            $banner->increment($type === 'clic' ? 'clicks' : 'views');
        }

        return response()->noContent();
    }
}

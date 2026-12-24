<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        if (app()->isProduction() && $host && ! str_starts_with(strtolower($host), 'www.')
            && strtolower($request->getHost()) === 'www.'.strtolower($host)) {
            return redirect()->away('https://'.$host.$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}

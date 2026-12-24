<?php

namespace App\Support;

use Illuminate\Http\Request;

class Seo
{
    public const FILTERS = ['sub', 'marca', 'min', 'max', 'inmediata', 'manana'];

    public static function url(string $path): string
    {
        return rtrim(config('app.url'), '/').'/'.ltrim($path, '/');
    }

    public static function canonical(Request $request): string
    {
        $query = [];
        if ($request->routeIs('shop.category', 'shop.search')) {
            $query = $request->only(self::FILTERS);
            if ($request->routeIs('shop.search') && $request->filled('q')) {
                $query['q'] = $request->query('q');
            }
            if ((int) $request->query('page', 1) > 1) {
                $query['page'] = (int) $request->query('page');
            }
        }

        return self::url($request->getPathInfo()).($query ? '?'.http_build_query($query) : '');
    }
}

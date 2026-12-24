<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Build;
use App\Models\Category;
use App\Models\Product;
use App\Support\PcGamerCatalog;
use App\Support\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $products = Product::publiclyVisible()->get(['id', 'slug', 'updated_at']);
        $builds = Build::live()->with('products')->get();
        $categories = Category::where('is_visible', true)
            ->where(fn ($q) => $q->whereHas('products', fn ($p) => $p->publiclyVisible())
                ->orWhereHas('children', fn ($c) => $c->where('is_visible', true)->whereHas('products', fn ($p) => $p->publiclyVisible())))
            ->get();
        $latestCatalog = $products->max('updated_at');
        $latestBuild = $builds->max(fn ($b) => $b->products->pluck('updated_at')->push($b->updated_at)->max());
        $paths = ['/' => 'home', '/tienda' => null, '/arma-tu-pc' => null,
            '/servicio-tecnico' => 'servicio-tecnico', '/asesoria' => 'asesoria', '/contacto' => 'contacto'];
        $urls = collect($paths)->map(function ($page, $path) use ($latestCatalog, $latestBuild, $categories) {
            $files = [resource_path('views/layouts/site.blade.php')];
            if ($page) {
                $files[] = resource_path('views/site/pages/'.$page.'.blade.php');
            } else {
                $files[] = resource_path($path === '/tienda' ? 'views/site/shop/index.blade.php' : 'js/builder/BuildLab.vue');
            }
            $dates = collect($files)->map(fn ($file) => CarbonImmutable::createFromTimestamp(filemtime($file)));
            if (in_array($path, ['/', '/tienda', '/arma-tu-pc'])) {
                $dates->push($latestCatalog, $latestBuild, $categories->max('updated_at'));
            }

            return ['loc' => Seo::url($path), 'lastmod' => $dates->filter()->max()];
        })->values();
        $urls = $urls->merge($categories->map(fn ($c) => ['loc' => Seo::url(route('shop.category', $c, false)), 'lastmod' => $c->updated_at]));
        $urls->push(['loc' => Seo::url('/pc-gamer'), 'lastmod' => PcGamerCatalog::items()->max('updated_at')
            ?? CarbonImmutable::createFromTimestamp(filemtime(resource_path('views/site/pages/pc-gamer.blade.php')))]);
        $urls = $urls->merge($products->map(fn ($p) => ['loc' => Seo::url(route('shop.product', $p, false)), 'lastmod' => $p->updated_at]));
        $urls = $urls->merge($builds->map(fn ($b) => ['loc' => Seo::url(route('shop.build', $b, false)),
            'lastmod' => $b->products->pluck('updated_at')->push($b->updated_at)->max()]));

        // La declaración XML va aquí y no en la vista: dentro de Blade cerraría el bloque PHP.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".view('site.sitemap', ['urls' => $urls])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $body = "User-agent: *\nDisallow: /admin\nDisallow: /cotizacion/\nDisallow: /carrito\nSitemap: ".Seo::url('/sitemap.xml')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}

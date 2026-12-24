<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Build;
use App\Support\PcGamerCatalog;
use App\Support\Seo;
use Illuminate\View\View;

class PcGamerController extends Controller
{
    public function __invoke(): View
    {
        $items = PcGamerCatalog::items();
        $faqs = [
            ['question' => '¿Envían PC gamer a todo México?', 'answer' => 'Sí, hacemos envíos a todo México. El costo y el tiempo de entrega se confirman al cotizar, según tu destino y el equipo elegido.'],
            ['question' => '¿Puedo armar una PC gamer a mi medida?', 'answer' => 'Sí. En Arma tu PC eliges las piezas del catálogo y revisas su compatibilidad. Al terminar recibes una cotización con folio y PDF.', 'url' => '/arma-tu-pc', 'link' => 'Arma tu PC a la medida'],
            ['question' => '¿Puedo recoger mi computadora en CDMX?', 'answer' => 'Sí, puedes acordar la entrega en nuestra tienda de Plaza de la Tecnología, en el Centro de la Ciudad de México. Confirma los detalles de tu pedido con nosotros.'],
            ['question' => '¿Cómo consulto la garantía?', 'answer' => 'Puedes consultar tu garantía con el folio GAR y el número de serie de la pieza o los últimos cuatro dígitos de tu teléfono en la sección de garantía. Si tienes dudas sobre la cobertura de un equipo, pregúntanos al cotizar.', 'url' => '/garantia', 'link' => 'Consultar garantía'],
            ['question' => '¿Qué cambia entre jugar en 1080p y 1440p?', 'answer' => '1440p tiene más píxeles y exige más a la tarjeta de video. La elección depende de tu monitor, los juegos y los ajustes gráficos; te ayudamos a equilibrar las piezas para ese uso.', 'url' => '/asesoria', 'link' => 'Elegir componentes para mi monitor'],
            ['question' => '¿Me ayudan a elegir mi primera PC gamer?', 'answer' => 'Sí. Cuéntanos qué quieres jugar, qué monitor usas y cuál es tu presupuesto. Te orientamos para elegir un equipo armado o una configuración a la medida.', 'url' => '/asesoria', 'link' => 'Pedir asesoría'],
        ];
        $canonical = Seo::url('/pc-gamer');
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'CollectionPage', '@id' => $canonical.'#page', 'url' => $canonical,
                    'name' => 'PC Gamer armadas y a tu medida', 'inLanguage' => 'es-MX',
                    'breadcrumb' => ['@id' => $canonical.'#breadcrumb'],
                    'mainEntity' => [
                        '@type' => 'ItemList', 'numberOfItems' => $items->count(),
                        'itemListElement' => $items->map(fn ($item, $index) => [
                            '@type' => 'ListItem', 'position' => $index + 1,
                            'item' => array_filter([
                                '@type' => 'Product', 'url' => $item['url'], 'name' => $item['name'], 'image' => $item['image'],
                                'offers' => $item['price'] !== null ? [
                                    '@type' => 'Offer', 'url' => $item['url'], 'priceCurrency' => 'MXN',
                                    'price' => number_format($item['price'], 2, '.', ''),
                                    'availability' => 'https://schema.org/'.match ($item['level']) {
                                        'ok' => 'InStock', 'low' => 'BackOrder', default => 'OutOfStock',
                                    },
                                    'seller' => ['@type' => 'Organization', 'name' => 'Tech Computer'],
                                ] : null,
                            ], fn ($value) => $value !== null),
                        ])->all(),
                    ],
                ],
                [
                    '@type' => 'BreadcrumbList', '@id' => $canonical.'#breadcrumb',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Inicio', 'item' => Seo::url('/')],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'PC Gamer', 'item' => $canonical],
                    ],
                ],
                [
                    '@type' => 'FAQPage', '@id' => $canonical.'#faq',
                    'mainEntity' => collect($faqs)->map(fn ($faq) => [
                        '@type' => 'Question', 'name' => $faq['question'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
                    ])->all(),
                ],
            ],
        ];

        return view('site.pages.pc-gamer', [
            'items' => $items, 'budgets' => PcGamerCatalog::budgets($items), 'faqs' => $faqs, 'jsonLd' => $jsonLd,
            'resolutionSlugs' => Build::live()->whereIn('slug', ['gamer-1080p', 'gamer-1440p'])->pluck('slug'),
        ]);
    }
}

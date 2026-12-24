<?php

namespace App\Services\Assistant;

use App\Models\Build;
use App\Models\Product;
use App\Services\QuoteService;
use App\Support\BuildSuggester;
use App\Support\BuildValidator;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Herramientas que el modelo puede pedir. Todo dato (precio, existencias, compatibilidad, folio) sale de aquí,
 * nunca del modelo. Cada resultado devuelve `data` (para el modelo) y `cards` (para pintar en el chat).
 */
class AssistantTools
{
    public const USES = ['gaming1080', 'gaming1440', 'gaming4k', 'stream', 'create', 'office'];

    public const LEVELS = ['esencial', 'equilibrada', 'alta', 'extrema'];

    public function __construct(private QuoteService $quotes) {}

    /** Definiciones en el formato de herramientas de Chat Completions. */
    public static function definitions(): array
    {
        $fn = fn (string $name, string $description, array $properties, array $required = []) => [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required, 'additionalProperties' => false],
            ],
        ];

        return [
            $fn('buscar_productos', 'Busca productos publicados en el catálogo de Tech Computer (componentes, PCs, periféricos, laptops, impresoras). Devuelve id, nombre, precio con IVA y disponibilidad.', [
                'consulta' => ['type' => 'string', 'description' => 'Texto a buscar, p. ej. "RTX 5060", "SSD 1TB", "monitor 27 144hz".'],
                'precio_max' => ['type' => 'number', 'description' => 'Precio máximo en pesos mexicanos con IVA.'],
                'solo_disponibles' => ['type' => 'boolean', 'description' => 'true para mostrar solo productos con existencia en tienda o en 24 horas.'],
            ], ['consulta']),
            $fn('ver_producto', 'Detalle de un producto del catálogo por id: descripción, especificaciones, garantía, precio y disponibilidad.', [
                'id' => ['type' => 'integer'],
            ], ['id']),
            $fn('equipos_armados', 'PCs gamer ya armadas y equipos publicados por la tienda, con precio total, piezas e ids.', [
                'precio_max' => ['type' => 'number', 'description' => 'Precio máximo en pesos con IVA.'],
            ]),
            $fn('propuestas_pc', 'Arma de 1 a 3 PCs completas y compatibles con piezas del catálogo (propuestas A, B y C) para un uso y presupuesto, con precio total. Úsala siempre que pidan una computadora.', [
                'uso' => ['type' => 'string', 'enum' => self::USES, 'description' => 'gaming1080, gaming1440, gaming4k, stream (jugar y transmitir), create (diseño/edición), office (oficina/escuela).'],
                'presupuesto' => ['type' => 'number', 'description' => 'Presupuesto máximo en pesos, si lo dio.'],
            ], ['uso']),
            $fn('crear_cotizacion', 'Crea y guarda la cotización con folio y PDF en cuanto el cliente eligió y dio nombre y WhatsApp. Para una PC usa "propuesta" (A, B o C) y agrega en "partidas" los extras (monitor, teclado, mouse…).', [
                'nombre' => ['type' => 'string', 'description' => 'Nombre del cliente.'],
                'whatsapp' => ['type' => 'string', 'description' => 'WhatsApp del cliente a 10 dígitos.'],
                'propuesta' => ['type' => 'string', 'description' => 'Letra de la PC elegida de propuestas_pc: A, B o C.'],
                'partidas' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['producto_id' => ['type' => 'integer'], 'cantidad' => ['type' => 'integer']], 'required' => ['producto_id', 'cantidad'], 'additionalProperties' => false]],
                'nombre_equipo' => ['type' => 'string', 'description' => 'Nombre corto si es una PC, p. ej. "PC para diseño".'],
                'notas' => ['type' => 'string', 'description' => 'Comentarios del cliente para el asesor.'],
            ], ['nombre', 'whatsapp']),
        ];
    }

    /** @return array{data: array, cards: array, quote?: array} */
    public function run(string $name, array $args, array $context = []): array
    {
        return match ($name) {
            'buscar_productos' => $this->search($args),
            'ver_producto' => $this->product($args),
            'equipos_armados' => $this->builds($args),
            'propuestas_pc' => $this->proposals($args),
            'sugerir_armado' => $this->suggest($args),
            'crear_cotizacion' => $this->quote($args, $context),
            default => ['data' => ['error' => 'Herramienta desconocida.'], 'cards' => []],
        };
    }

    private function search(array $args): array
    {
        $term = mb_substr(trim((string) ($args['consulta'] ?? '')), 0, 80);
        if (mb_strlen($term) < 2) {
            return ['data' => ['error' => 'Escribe al menos dos letras para buscar.'], 'cards' => []];
        }
        // Misma búsqueda "de vendedor" que usa el servidor antes de la IA: sinónimos, singulares, relleno y ampliación.
        $found = CatalogLookup::find($term, isset($args['precio_max']) && is_numeric($args['precio_max']) ? (float) $args['precio_max'] : null, ! empty($args['solo_disponibles']));
        $products = $found['products'];
        $data = ['resultados' => $products->map(fn (Product $p) => $this->summary($p))->all()];
        if ($products->isNotEmpty() && ! $found['exact']) {
            $data['nota'] = "Sin coincidencia exacta para \"{$term}\"; resultados de una búsqueda más amplia con \"{$found['query']}\". Aclara al cliente que son alternativas.";
        } elseif ($products->isEmpty()) {
            $data['sugerencia'] = 'No apareció ni con sinónimos ni ampliando la búsqueda. Dilo así y ofrece que un asesor lo consiga por WhatsApp.';
        }

        return [
            'data' => $data,
            'cards' => $products->take(6)->map(fn (Product $p) => $this->card($p))->all(),
        ];
    }

    private function product(array $args): array
    {
        $product = Product::publiclyVisible()->with('brand:id,name', 'category:id,name', 'images')->find((int) ($args['id'] ?? 0));
        if (! $product) {
            return ['data' => ['error' => 'Ese producto no está disponible en el catálogo.'], 'cards' => []];
        }
        $specs = collect($product->specs ?? [])->filter(fn ($value) => is_scalar($value) && $value !== '')->take(10)->all();

        return [
            'data' => [...$this->summary($product), 'descripcion' => mb_substr(strip_tags((string) ($product->short_description ?: $product->description)), 0, 300), 'especificaciones' => $specs, 'garantia_meses' => $product->warranty_months],
            'cards' => [$this->card($product)],
        ];
    }

    private function builds(array $args): array
    {
        $max = isset($args['precio_max']) && is_numeric($args['precio_max']) ? (float) $args['precio_max'] : null;
        $builds = Build::live()->with('products.brand:id,name', 'products.images')->get()->map(function (Build $build) {
            $parts = $build->products->filter(fn (Product $p) => ! $p->trashed() && $p->is_published);

            return [
                'tipo' => 'equipo', 'nombre' => $build->name, 'precio' => $build->total(),
                'disponibilidad' => $build->availability()[1], 'url' => Seo::url(route('shop.build', $build, false)),
                'piezas' => $parts->map(fn (Product $p) => ['producto_id' => $p->id, 'nombre' => $p->name, 'cantidad' => (int) ($p->pivot->quantity ?? 1), 'precio' => $p->publicPrice()])->values()->all(),
            ];
        });
        $pcs = Product::publiclyVisible()->with('brand:id,name', 'images')
            ->whereHas('category', fn ($q) => $q->where('slug', 'pcs-armadas')->orWhereHas('parent', fn ($p) => $p->where('slug', 'pcs-armadas')))
            ->orderByDesc('is_featured')->limit(12)->get()
            ->map(fn (Product $p) => ['tipo' => 'pc', ...$this->summary($p), 'url' => Seo::url(route('shop.product', $p, false)), 'imagen' => $p->imageUrl()]);
        $items = $builds->toBase()->concat($pcs)
            ->filter(fn ($item) => $max === null || ($item['precio'] !== null && $item['precio'] <= $max))
            ->sortBy(fn ($item) => $item['precio'] ?? PHP_INT_MAX)->take(6)->values();

        return [
            // Enlaces e imágenes van en las tarjetas; al modelo solo lo necesario para recomendar y cotizar.
            'data' => ['equipos' => $items->map(fn ($item) => collect($item)->except(['url', 'imagen'])->all())->all()],
            'cards' => $items->take(6)->map(fn ($item) => [
                'kind' => $item['tipo'] === 'equipo' ? 'build' : 'product', 'name' => $item['nombre'], 'price' => $item['precio'],
                'availability' => $item['disponibilidad'], 'url' => $item['url'], 'image' => $item['imagen'] ?? null,
                'parts' => array_map(fn ($p) => $p['nombre'], $item['piezas'] ?? []),
            ])->all(),
        ];
    }

    /**
     * Hasta 3 PCs completas (A, B, C) para un uso y presupuesto, con piezas compatibles del catálogo y precio total.
     * Las piezas se recuerdan en la sesión (`proposals`) para cotizar "la B" sin que la IA escriba ids.
     */
    public function proposals(array $args): array
    {
        $use = in_array($args['uso'] ?? null, self::USES, true) ? $args['uso'] : 'gaming1080';
        $budget = is_numeric($args['presupuesto'] ?? null) && $args['presupuesto'] > 0 ? (float) $args['presupuesto'] : null;
        $levels = ['esencial' => 'Accesible', 'equilibrada' => 'Equilibrada', 'alta' => 'Alto rendimiento', 'extrema' => 'Tope de gama'];

        $options = collect($levels)->map(function (string $label, string $level) use ($use) {
            // El armador puede tardar unos segundos: se guarda 30 min por uso y nivel; los precios se leen frescos.
            $slots = Cache::remember("assistant:propuesta:{$use}:{$level}", now()->addMinutes(30), function () use ($use, $level) {
                $suggestion = BuildSuggester::suggest($use, $level);

                return $suggestion['unavailable'] ? [] : collect($suggestion['parts'])->map(fn (Product $p, $slot) => ['slot' => $slot, 'id' => $p->id])->values()->all();
            });
            $products = Product::publiclyVisible()->whereIn('id', array_column($slots, 'id'))->get()->keyBy('id');
            if (! $slots || $products->count() !== count($slots)) {
                return null;
            }
            $parts = collect($slots)->map(fn ($s) => ['pieza' => BuildValidator::LABELS[$s['slot']] ?? $s['slot'], 'producto_id' => $s['id'], 'nombre' => $products[$s['id']]->name, 'precio' => $products[$s['id']]->publicPrice()]);
            $total = $parts->every(fn ($p) => $p['precio'] !== null) ? round($parts->sum('precio'), 2) : null;

            return ['nivel' => $label, 'piezas' => $parts->all(), 'total' => $total, 'ids' => array_column($slots, 'id')];
        })->filter()->unique(fn ($o) => implode(',', $o['ids']))->values();

        if ($options->isEmpty()) {
            return ['data' => ['error' => 'Hoy no hay piezas suficientes en existencia para armar esa PC. Ofrece que un asesor la arme por WhatsApp.'], 'cards' => []];
        }
        $note = null;
        if ($budget) {
            $within = $options->filter(fn ($o) => $o['total'] !== null && $o['total'] <= $budget);
            $chosen = $within->sortByDesc('total')->take(3)->sortBy('total')->values();
            if ($chosen->isEmpty()) {
                $chosen = $options->sortBy(fn ($o) => $o['total'] ?? PHP_INT_MAX)->take(1)->values();
                $note = 'Ninguna propuesta cabe en el presupuesto; esta es la más cercana. Dilo con honestidad y ofrece ajustar piezas con un asesor.';
            }
        } else {
            $chosen = $options->take(3)->values();
        }

        $proposals = [];
        $data = [];
        $cards = [];
        foreach ($chosen as $i => $option) {
            $letter = chr(65 + $i);
            $name = 'PC '.self::useLabel($use).' · '.$option['nivel'];
            $proposals[$letter] = ['ids' => $option['ids'], 'name' => mb_substr($name, 0, 60), 'total' => $option['total']];
            $data[] = ['propuesta' => $letter, 'nivel' => $option['nivel'], 'total' => $option['total'],
                'piezas' => collect($option['piezas'])->map(fn ($p) => $p['pieza'].': '.$p['nombre'])->all()];
            $cards[] = ['kind' => 'build', 'name' => "Propuesta {$letter} · {$option['nivel']}", 'price' => $option['total'], 'availability' => null,
                'url' => Seo::url('/arma-tu-pc'), 'image' => null, 'parts' => collect($option['piezas'])->map(fn ($p) => $p['pieza'].': '.$p['nombre'])->all()];
        }

        return [
            'data' => array_filter(['uso' => self::useLabel($use), 'presupuesto' => $budget, 'propuestas' => $data, 'nota' => $note,
                'siguiente_paso' => 'Presenta las propuestas por su letra, nivel y total, di en una línea para qué sirve cada una y pregunta cuál le late. Si quiere monitor, teclado o mouse, búscalos con buscar_productos.']),
            'cards' => $cards,
            'proposals' => $proposals,
        ];
    }

    private function suggest(array $args): array
    {
        $use = in_array($args['uso'] ?? null, self::USES, true) ? $args['uso'] : 'gaming1080';
        $level = in_array($args['nivel'] ?? null, self::LEVELS, true) ? $args['nivel'] : 'equilibrada';
        $suggestion = BuildSuggester::suggest($use, $level);
        $parts = collect($suggestion['parts'] ?? [])->map(fn (Product $p, $slot) => [
            'pieza' => BuildValidator::LABELS[$slot] ?? $slot, 'producto_id' => $p->id, 'nombre' => $p->name,
            'precio' => $p->publicPrice(), 'disponibilidad' => $p->stockLabel(),
        ])->values();
        if ($parts->isEmpty()) {
            return ['data' => ['error' => $suggestion['message'] ?? 'No hay piezas suficientes en existencia para ese armado. Ofrece asesoría por WhatsApp.'], 'cards' => []];
        }
        $total = $parts->every(fn ($p) => $p['precio'] !== null) ? round($parts->sum('precio'), 2) : null;

        return [
            'data' => ['uso' => $use, 'nivel' => $level, 'piezas' => $parts->all(), 'total' => $total, 'nota' => $suggestion['message'] ?? null,
                'compatibilidad' => 'Revisada con las reglas del configurador.'],
            'cards' => [[
                'kind' => 'build', 'name' => 'Armado sugerido · '.self::useLabel($use), 'price' => $total,
                'availability' => null, 'url' => Seo::url('/arma-tu-pc'), 'image' => null,
                'parts' => $parts->map(fn ($p) => $p['pieza'].': '.$p['nombre'])->all(),
            ]],
        ];
    }

    /** @param  array{quotes_today?: int}  $context */
    private function quote(array $args, array $context): array
    {
        if (($context['quotes_today'] ?? 0) >= 3) {
            return ['data' => ['error' => 'Ya se generaron varias cotizaciones en esta conversación. Ofrece continuar por WhatsApp.'], 'cards' => []];
        }
        $name = trim(mb_substr((string) ($args['nombre'] ?? ''), 0, 120));
        $phone = preg_replace('/\D/', '', (string) ($args['whatsapp'] ?? ''));
        if (mb_strlen($name) < 2) {
            return ['data' => ['error' => 'Falta el nombre del cliente.'], 'cards' => []];
        }
        if (! preg_match('/^(52)?\d{10}$/', $phone)) {
            return ['data' => ['error' => 'El WhatsApp debe tener 10 dígitos. Pídeselo de nuevo al cliente.'], 'cards' => []];
        }
        $rows = collect($args['partidas'] ?? [])->filter(fn ($row) => is_array($row) && isset($row['producto_id']))->take(20)
            ->map(fn ($row) => ['product_id' => (int) $row['producto_id'], 'quantity' => min(10, max(1, (int) ($row['cantidad'] ?? 1)))]);
        // "La propuesta B": las piezas salen de lo que el servidor armó y guardó en la sesión, no de ids escritos por la IA.
        $letter = strtoupper(trim((string) ($args['propuesta'] ?? '')));
        if ($letter !== '') {
            $proposal = $context['proposals'][$letter] ?? null;
            if (! $proposal) {
                return ['data' => ['error' => "No encuentro la propuesta {$letter}. Vuelve a llamar propuestas_pc y ofrece las opciones de nuevo."], 'cards' => []];
            }
            $extras = $rows->reject(fn ($row) => in_array($row['product_id'], $proposal['ids'], true));
            $rows = collect($proposal['ids'])->map(fn ($id) => ['product_id' => (int) $id, 'quantity' => 1])->concat($extras)->values();
            $args['nombre_equipo'] = ($args['nombre_equipo'] ?? '') ?: $proposal['name'];
        }
        if ($rows->isEmpty()) {
            return ['data' => ['error' => 'La cotización necesita al menos un producto.'], 'cards' => []];
        }
        $products = Product::publiclyVisible()->with('category:id,builder_slot')->whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');
        $unknown = $rows->pluck('product_id')->reject(fn ($id) => $products->has($id))->values();
        if ($unknown->isNotEmpty()) {
            return ['data' => ['error' => 'Estos ids no están en el catálogo: '.$unknown->implode(', ').'. Usa solo ids que devolvieron las herramientas.'], 'cards' => []];
        }

        $notes = trim(mb_substr((string) ($args['notas'] ?? ''), 0, 800));
        $check = $this->checkBuild($products);
        if ($check['errors']) {
            return ['data' => ['error' => 'Las piezas no son compatibles.', 'detalles' => $check['errors']], 'cards' => []];
        }
        if ($check['missing']) {
            $notes = trim($notes."\nSin ".implode(', ', $check['missing']).': te recomendamos opciones.');
        }
        $notes = trim("Cotización generada por el asistente en línea.\n".$notes);

        $quote = $this->quotes->createFromCart(['name' => $name, 'phone' => $phone], $rows->all(), 'assistant',
            mb_substr(trim((string) ($args['nombre_equipo'] ?? '')), 0, 60) ?: null, $notes);
        $result = [
            'folio' => $quote->folio, 'total' => (float) $quote->total, 'url' => $quote->publicUrl(),
            'pdf' => route('quotes.public.pdf', $quote->public_token), 'whatsapp' => $quote->businessWhatsappUrl(),
            'pdf_anexos' => route('quotes.public.pdf.annex', $quote->public_token),
            'precios_pendientes' => (bool) $quote->has_pending_prices,
        ];

        return [
            // Los enlaces van en los botones del chat; al modelo solo el folio y el total.
            'data' => [...collect($result)->only(['folio', 'total', 'precios_pendientes'])->all(), 'advertencias' => $check['warnings'],
                'siguiente_paso' => 'Dile que descargue el PDF con el botón del chat y que toque "Enviar por WhatsApp" para mandarnos el folio; un asesor le responde por ahí.'],
            'cards' => [],
            'quote' => $result,
            'quote_id' => $quote->id,
        ];
    }

    /** Si hay dos o más piezas del configurador se trata como una PC y se valida con las mismas reglas del armador. */
    private function checkBuild(Collection $products): array
    {
        $parts = $products->filter(fn (Product $p) => $p->category?->builder_slot);
        if ($parts->count() < 2) {
            return ['errors' => [], 'missing' => [], 'warnings' => []];
        }
        $bySlot = $parts->groupBy(fn (Product $p) => $p->category->builder_slot);
        $repeated = $bySlot->filter(fn ($group) => $group->count() > 1)->keys();
        if ($repeated->isNotEmpty()) {
            return ['errors' => ['Solo puede ir una pieza de cada tipo en un armado ('.$repeated->map(fn ($slot) => BuildValidator::LABELS[$slot] ?? $slot)->implode(', ').').'], 'missing' => [], 'warnings' => []];
        }
        $specs = $bySlot->map(fn ($group) => $group->first()->compatibilityPart())->all();

        return ['errors' => BuildValidator::errors($specs), 'missing' => BuildValidator::missing($specs), 'warnings' => BuildValidator::warnings($specs)];
    }

    private function summary(Product $p): array
    {
        return CatalogLookup::summary($p);
    }

    private function card(Product $p): array
    {
        return CatalogLookup::card($p);
    }

    public static function useLabel(string $use): string
    {
        return ['gaming1080' => 'Gaming 1080p', 'gaming1440' => 'Gaming 1440p', 'gaming4k' => 'Gaming 4K', 'stream' => 'Jugar y transmitir', 'create' => 'Diseño y edición', 'office' => 'Oficina y escuela'][$use] ?? $use;
    }
}

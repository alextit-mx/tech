<?php

namespace App\Services\Assistant;

use App\Models\Brand;
use App\Models\Product;
use App\Support\ProductSearch;
use App\Support\Seo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Búsqueda "como la haría un vendedor": quita relleno ("manejan", "tienen", "busco"), entiende sinónimos
 * (diadema = audífonos = headset), singulares y montos, y amplía hasta encontrar algo antes de rendirse.
 * La usa el servidor para buscar ANTES de llamar a la IA, para que el asistente nunca pregunte sin haber buscado.
 */
class CatalogLookup
{
    private const STOP = ['manejan', 'maneja', 'manejas', 'tienen', 'tiene', 'tienes', 'hay', 'busco', 'buscas', 'buscando', 'quiero', 'quisiera', 'necesito', 'ocupo', 'venden', 'vende', 'vendes', 'precio', 'precios', 'cuanto', 'cuesta', 'cuestan', 'costo', 'de', 'del', 'la', 'las', 'el', 'los', 'un', 'una', 'unos', 'unas', 'para', 'con', 'sin', 'y', 'o', 'en', 'me', 'mi', 'mis', 'por', 'favor', 'algo', 'alguna', 'alguno', 'algun', 'que', 'hola', 'buenas', 'buenos', 'tardes', 'dias', 'noches', 'disponible', 'disponibles', 'existencia', 'hasta', 'menos', 'maximo', 'presupuesto', 'pesos', 'mxn', 'mil', 'barato', 'barata', 'economico', 'economica', 'bueno', 'buena', 'mejor', 'ustedes', 'aqui', 'ahi', 'tambien', 'otra', 'otro', 'otros', 'otras', 'modelo', 'marca', 'cotiza', 'cotizar', 'cotizacion', 'cotizala', 'cotizame', 'equilibrada', 'equilibrado', 'accesible', 'potente', 'basica', 'basico', 'gama', 'opcion', 'propuesta', 'ver', 'muestrame', 'ensename', 'dame', 'puedes', 'podrias', 'saber', 'si', 'no', 'es', 'son', 'esta', 'estan', 'como', 'cual', 'cuales', 'tipo'];

    /** Sinónimos por raíz (sin acentos, en singular). */
    private const SYNONYMS = [
        'diadema' => ['audifono', 'headset', 'auricular'], 'audifono' => ['diadema', 'headset', 'auricular'],
        'headset' => ['diadema', 'audifono'], 'auricular' => ['audifono', 'diadema'], 'cascos' => ['audifono', 'diadema'],
        'laptop' => ['portatil', 'notebook'], 'portatil' => ['laptop', 'notebook'], 'notebook' => ['laptop'],
        'computadora' => ['pc'], 'compu' => ['pc'], 'bocina' => ['altavoz'], 'altavoz' => ['bocina'], 'raton' => ['mouse'],
        'pantalla' => ['monitor'], 'grafica' => ['tarjeta de video'], 'gpu' => ['tarjeta de video'], 'disco' => ['ssd', 'hdd'],
        'memoria' => ['ram'], 'nobreak' => ['ups'], 'camara' => ['webcam'], 'webcam' => ['camara'], 'mouse' => ['raton'],
    ];

    /** Palabras que delatan que preguntan por un producto concreto. */
    private const PRODUCT_WORDS = ['audifono', 'diadema', 'headset', 'auricular', 'bocina', 'altavoz', 'mouse', 'raton', 'teclado', 'monitor', 'pantalla', 'laptop', 'portatil', 'notebook', 'impresora', 'multifuncional', 'toner', 'cartucho', 'tinta', 'tarjeta', 'grafica', 'gpu', 'rtx', 'gtx', 'radeon', 'procesador', 'cpu', 'ryzen', 'intel', 'core', 'memoria', 'ram', 'ssd', 'disco', 'nvme', 'fuente', 'gabinete', 'motherboard', 'placa', 'disipador', 'ventilador', 'enfriamiento', 'webcam', 'camara', 'microfono', 'silla', 'router', 'switch', 'cable', 'adaptador', 'hub', 'usb', 'ups', 'nobreak', 'regulador', 'tablet', 'consola', 'control', 'gamepad', 'mousepad', 'combo', 'proyector', 'escaner', 'licencia', 'office', 'windows', 'antivirus', 'cascos'];

    /** Si solo hablan de una PC completa, la IA usa equipos_armados / sugerir_armado. */
    private const PC_WORDS = ['pc', 'computadora', 'compu', 'equipo', 'gamer', 'armada', 'armado', 'escritorio'];

    /** @return array{words: list<string>, max: ?float} */
    public static function parse(string $text): array
    {
        $text = ProductSearch::normalize($text);
        $max = null;
        // Montos: "$25,000", "25 mil", "25k", "2000 pesos" → tope de precio, y se quitan de la búsqueda.
        if (preg_match('/\$\s?([\d.,]+)\s*(mil|k)?|([\d.,]+)\s*(mil|k|pesos|mxn)\b/u', $text, $m)) {
            $number = (float) str_replace(',', '', $m[1] !== '' ? $m[1] : $m[3]);
            $max = in_array($m[2] ?? '', ['mil', 'k'], true) || in_array($m[4] ?? '', ['mil', 'k'], true) ? $number * 1000 : $number;
            $text = str_replace($m[0], ' ', $text);
        } elseif (preg_match('/\b(?:maximo|hasta|presupuesto|tope|menos de)\s*(?:de\s*)?([\d][\d.,]{3,})/u', $text, $m)) {
            // "de máximo 30000", "presupuesto 25,000": número de 4 o más cifras después de la palabra.
            $max = (float) str_replace(',', '', $m[1]);
            $text = str_replace($m[0], ' ', $text);
        }
        $words = [];
        foreach (preg_split('/[^a-z0-9]+/', $text) as $word) {
            if ($word === '' || in_array($word, self::STOP, true) || (mb_strlen($word) < 2 && ! ctype_digit($word))) {
                continue;
            }
            $words[] = self::stem($word);
        }

        return ['words' => array_values(array_unique($words)), 'max' => $max > 0 ? $max : null];
    }

    /** Singular aproximado; con búsqueda por subcadena basta con la raíz ("monitores" → "monitor", "cables" → "cabl"). */
    public static function stem(string $word): string
    {
        if (mb_strlen($word) < 5 || ! ctype_alpha($word) || ! str_ends_with($word, 's')) {
            return $word;
        }
        $word = substr($word, 0, -1);

        return preg_match('/[rlndz]e$/', $word) ? substr($word, 0, -1) : $word;
    }

    public static function looksLikeProduct(string $text): bool
    {
        $words = self::parse($text)['words'];
        if (! $words) {
            return false;
        }
        $product = collect($words)->contains(fn ($w) => self::isProductWord($w) || self::isBrand($w) || self::isModel($w));
        $onlyPc = collect($words)->every(fn ($w) => in_array($w, self::PC_WORDS, true) || ctype_digit($w));

        return $product && ! $onlyPc;
    }

    /** ¿Pide una computadora completa? (no una pieza suelta) */
    public static function wantsPc(string $text): bool
    {
        return (bool) preg_match('/\b(pc|pcs|computadora|computadoras|compu|equipo|equipos|cpu completo|armada|armado|maquina)\b/u', ProductSearch::normalize($text));
    }

    /** Uso de la PC según lo que escribe el cliente; null si no lo dice. */
    public static function pcUse(string $text): ?string
    {
        $text = ProductSearch::normalize($text);
        $rules = [
            'create' => '/dise[nñ]o|photoshop|illustrator|ilustrator|ilustraitor|editar|edicion|video|render|autocad|3d|premiere|after effects|blender|arquitect|creativ|corel/u',
            'stream' => '/stream|transmitir|twitch|kick|obs\b/u',
            'office' => '/oficina|escuela|tareas|office|excel|word|contabil|administrativ|navegar|escolar/u',
            'gaming4k' => '/\b4k\b|2160/u',
            'gaming1440' => '/1440|\b2k\b|qhd/u',
            'gaming1080' => '/gam(er|ing)|jugar|juegos|1080|fortnite|valorant|warzone|minecraft|gta|lol\b|league|cs2|apex|fifa|fc ?2\d/u',
        ];
        foreach ($rules as $use => $pattern) {
            if (preg_match($pattern, $text)) {
                return $use;
            }
        }

        return null;
    }

    /** Consultas a intentar, de la más precisa a la más amplia (máximo 8). */
    public static function candidates(string $text): array
    {
        $words = array_values(array_filter(self::parse($text)['words'], fn ($w) => ! in_array($w, self::PC_WORDS, true) || count(self::parse($text)['words']) === 1));
        if (! $words) {
            return [];
        }
        $out = [implode(' ', $words)];
        foreach ($words as $i => $word) {
            foreach (self::SYNONYMS[$word] ?? [] as $synonym) {
                $variant = $words;
                $variant[$i] = $synonym;
                $out[] = implode(' ', $variant);
            }
        }
        $brands = array_values(array_filter($words, fn ($w) => self::isBrand($w)));
        $models = array_values(array_filter($words, fn ($w) => self::isModel($w)));
        if ($brands && $models) {
            $out[] = implode(' ', [...$brands, ...$models]);
        }
        foreach ($brands as $brand) {
            $out[] = $brand;
        }
        foreach ($models as $model) {
            $out[] = $model;
        }
        for ($n = count($words) - 1; $n >= 1; $n--) {
            $out[] = implode(' ', array_slice($words, 0, $n));
        }
        foreach (collect($words)->sortByDesc(fn ($w) => mb_strlen($w)) as $word) {
            if (mb_strlen($word) >= 3) {
                $out[] = $word;
            }
        }

        return array_slice(array_values(array_unique($out)), 0, 8);
    }

    /** @return array{products: Collection, query: ?string, exact: bool, max: ?float} */
    public static function find(string $text, ?float $max = null, bool $available = false, int $limit = 6): array
    {
        $max ??= self::parse($text)['max'];
        $candidates = self::candidates($text);
        foreach ($candidates as $index => $query) {
            $search = ProductSearch::apply(Product::publiclyVisible()->with('brand:id,name', 'category:id,name', 'images'), $query);
            if ($max) {
                $search->where('price_mode', 'show')->where('price', '<=', $max);
            }
            if ($available) {
                $search->where(fn ($q) => $q->where('stock', '>', 0)->orWhere('stock_24h', '>', 0));
            }
            $products = $search->limit($limit)->get();
            if ($products->isNotEmpty()) {
                return ['products' => $products, 'query' => $query, 'exact' => $index === 0, 'max' => $max];
            }
        }

        return ['products' => collect(), 'query' => $candidates[0] ?? null, 'exact' => false, 'max' => $max];
    }

    /** Palabras que pidió el cliente y que no están en la búsqueda que sí dio resultados (p. ej. una marca que no tenemos). */
    public static function missingWords(string $text, ?string $usedQuery): array
    {
        $used = explode(' ', (string) $usedQuery);
        $synonyms = collect($used)->flatMap(fn ($w) => [$w, ...(self::SYNONYMS[$w] ?? [])])->all();

        return array_values(array_filter(self::parse($text)['words'], fn ($w) => ! in_array($w, $synonyms, true) && ! in_array($w, self::PC_WORDS, true)));
    }

    /** Lo mínimo para recomendar y cotizar (cada campo se paga en tokens). */
    public static function summary(Product $p): array
    {
        return ['producto_id' => $p->id, 'nombre' => $p->name, 'categoria' => $p->category?->name, 'precio' => $p->publicPrice(), 'disponibilidad' => $p->stockLabel()];
    }

    public static function card(Product $p): array
    {
        return ['kind' => 'product', 'name' => $p->name, 'price' => $p->publicPrice(), 'availability' => $p->stockLabel(),
            'url' => Seo::url(route('shop.product', $p, false)), 'image' => $p->imageUrl(), 'parts' => []];
    }

    private static function isProductWord(string $word): bool
    {
        foreach (self::PRODUCT_WORDS as $stem) {
            if ($word === $stem || (mb_strlen($word) >= 4 && (str_starts_with($word, $stem) || str_starts_with($stem, $word)))) {
                return true;
            }
        }

        return false;
    }

    private static function isModel(string $word): bool
    {
        return mb_strlen($word) >= 3 && preg_match('/\d/', $word) && ! preg_match('/^\d{5,}$/', $word);
    }

    private static function isBrand(string $word): bool
    {
        $brands = Cache::remember('assistant:brands', 3600, fn () => Brand::pluck('name')
            ->map(fn ($name) => ProductSearch::normalize($name))->filter(fn ($n) => mb_strlen($n) >= 2)->values()->all());

        return in_array($word, $brands, true);
    }
}

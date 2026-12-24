<?php

namespace App\Services\Catalog;

use App\Console\Commands\ImportProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\User;
use App\Support\Hardware\SpecExtractor;
use App\Support\PendingSpecs;
use App\Support\Xlsx;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Subir un Excel desde Productos: actualiza por SKU y agrega los productos nuevos.
 *
 * La lista del proveedor manda: lo publicado que no venga en ella se oculta de la tienda (nunca se borra) y queda
 * marcado para avisar en las cotizaciones internas; si vuelve en una lista posterior, se publica solo. No aplica a
 * productos marcados «no depende de la lista» ni al Excel del portal (suele subirse por partes). No restaura archivados.
 * La revisión corre exactamente lo mismo dentro de una transacción que se deshace al final: los números que ve
 * el usuario son los que pasarán al aplicar.
 *
 * Formatos (se detectan por los encabezados):
 * - supplier: lista del proveedor (ID | PRODUCTO | PRECIO | CENTRO | 24H), con las reglas de lista_precios.py.
 *   En productos existentes solo cambian precio, existencias, garantía y la nota de condición.
 * - portal: el Excel que descarga el portal (SKU, Producto, Precio con IVA…). Se aplican las columnas que vengan.
 */
class PriceListImport
{
    public const SUPPLIER = 'supplier';

    public const PORTAL = 'portal';

    private const PORTAL_COLUMNS = ['SKU', 'PRODUCTO', 'CATEGORIA', 'MARCA', 'COSTO', 'MONEDA', 'PRECIO CON IVA',
        'PRECIO EN TIENDA', 'EXISTENCIA', 'LLEGA EN 24 H', 'PUBLICADO', 'DESTACADO', 'GARANTIA (MESES)'];

    private array $summary = [];

    /** @var array<string, int> slug => id */
    private array $categories = [];

    /** @var array<string, int> nombre normalizado => id */
    private array $categoryNames = [];

    /** @var array<string, int> slug => id */
    private array $brands = [];

    private bool $canCost;

    /** @var array<string, int> categoría que no existe => productos nuevos que se fueron a "Otros accesorios" */
    private array $missing = [];

    /** Precio del archivo (costo sin ganancia) de la fila actual, cuando se usa ganancia. */
    private ?float $base = null;

    /**
     * @param  float|null  $markup  ganancia en % (15, 20, 30…): si viene, el precio del archivo se toma como costo sin
     *                              ganancia y el precio de venta = costo + ese porcentaje.
     */
    /** @var array<string, true> SKU que vienen en la lista del proveedor */
    private array $seen = [];

    /** Remates y caja abierta (por la condición de la lista o, en la base, por su nota o SKU OB…/REM…). */
    private const OUTLET = ['Remate', 'Caja abierta'];

    public function __construct(private User $user, private ?float $markup = null, private bool $hideMissing = true, private bool $includeOutlet = true)
    {
        $this->canCost = $user->can('view-margins');
        $this->markup = $markup !== null && $markup > 0 ? round($markup, 2) : null;
    }

    private function withMarkup(float $price): float
    {
        $this->base = $price;

        return $this->markup === null ? $price : round($price * (1 + $this->markup / 100), 2);
    }

    /** Costo sin ganancia y ganancia de la fila, para la revisión. */
    private function margin(mixed $final): array
    {
        if ($this->markup === null || $this->base === null || $final === null) {
            return [];
        }

        return ['base' => $this->base, 'profit' => round((float) $final - $this->base, 2)];
    }

    /** Revisión (apply = false) o aplicación (apply = true). Lanza RuntimeException con un mensaje para el usuario. */
    public function run(string $path, bool $apply): array
    {
        @set_time_limit(900);
        $rows = Xlsx::read($path);
        [$format, $headerRow, $map] = self::detect($rows);

        $this->summary = [
            'format' => $format,
            'format_label' => $format === self::SUPPLIER ? 'Lista de precios del proveedor' : 'Excel descargado del portal',
            'rows' => 0, 'created' => 0, 'updated' => 0, 'price_changes' => 0, 'unchanged' => 0, 'archived' => 0,
            'errors' => 0, 'price_examples' => [], 'new_examples' => [], 'error_list' => [], 'notes' => [],
            'markup' => $this->markup, 'applied' => $apply,
            'hide_missing' => $this->hideMissing && $format === self::SUPPLIER,
            'hidden' => 0, 'hidden_examples' => [], 'restored' => 0, 'restored_examples' => [],
            // Aplica a los dos formatos (antes el Excel del portal la ignoraba y los remates seguían a la vista).
            'include_outlet' => $this->includeOutlet,
            'outlet_skipped' => 0, 'outlet_hidden' => 0, 'outlet_examples' => [],
        ];

        DB::beginTransaction();
        try {
            $this->prepareCategories();
            foreach ($rows as $number => $cells) {
                if ($number <= $headerRow) {
                    continue;
                }
                $this->base = null;
                $format === self::SUPPLIER ? $this->supplierRow($number, $cells, $map) : $this->portalRow($number, $cells, $map);
            }
            if (! $this->summary['include_outlet']) {
                $this->hideOutlet();
            }
            if ($this->summary['hide_missing']) {
                $this->hideMissing();
            }
            if ($this->missing) {
                arsort($this->missing);
                $list = implode(', ', array_map(fn ($slug, $n) => "{$slug} ({$n})", array_keys($this->missing), $this->missing));
                $this->note(array_sum($this->missing).' productos nuevos van a «Otros accesorios» porque su categoría no existe en el '
                    ."portal: {$list}. Puedes moverlos después.");
            }
            $apply ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        // La casilla decide si el público ve los remates y la caja abierta (tienda, carrito, cotizaciones en línea,
        // Arma tu PC y asistente). Es el mismo ajuste de Configuración: se puede cambiar sin subir otra lista.
        if ($apply) {
            Product::setOutletVisible($this->includeOutlet);
        }

        if ($apply && ($this->summary['created'] || $this->summary['updated'] || $this->summary['hidden'] || $this->summary['outlet_hidden'])) {
            Artisan::call('equipos:revisar');
            PendingSpecs::forgetCounts();
            Cache::forget('shop.home');
        }

        return $this->summary;
    }

    /**
     * Formato, fila de encabezados y columnas.
     *
     * @param  array<int, list<string>>  $rows
     * @return array{0: string, 1: int, 2: array<string, int>}
     */
    public static function detect(array $rows): array
    {
        // Los encabezados pueden venir en la fila 1 o debajo del aviso del proveedor (fila 2…5).
        foreach (array_slice($rows, 0, 5, true) as $number => $cells) {
            $header = [];
            foreach ($cells as $i => $title) {
                $key = self::key($title);
                if ($key !== '' && ! isset($header[$key])) {
                    $header[$key] = $i;
                }
            }
            // Sinónimos de la lista del proveedor: UPC es el mismo identificador que ID; CENT = CENTRO.
            foreach (['UPC' => 'ID', 'CENT' => 'CENTRO'] as $alias => $canonical) {
                if (isset($header[$alias]) && ! isset($header[$canonical])) {
                    $header[$canonical] = $header[$alias];
                }
            }
            if (count(array_intersect_key($header, array_flip(SupplierPriceList::HEADERS))) === count(SupplierPriceList::HEADERS)) {
                return [self::SUPPLIER, $number, $header];
            }
            if (isset($header['SKU']) && (isset($header['PRECIO CON IVA']) || isset($header['PRODUCTO']))) {
                return [self::PORTAL, $number, array_intersect_key($header, array_flip(self::PORTAL_COLUMNS))];
            }
        }

        throw new RuntimeException('No reconozco el formato del Excel. Debe traer las columnas ID (o UPC), PRODUCTO, PRECIO, CENTRO y 24H '
            .'(lista del proveedor) o SKU, Producto y Precio con IVA (el Excel que se descarga en Productos).');
    }

    /** "Garantía (meses)" → "GARANTIA (MESES)". */
    private static function key(string $title): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::upper(Str::ascii($title))));
    }

    private function prepareCategories(): void
    {
        // Las categorías que la lista del proveedor necesita y el árbol inicial no trae (igual que productos:importar).
        $sort = (int) Category::max('sort') + 1;
        foreach (ImportProducts::NEW_CATEGORIES as $slug => [$name, $parent]) {
            Category::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'parent_id' => $parent ? Category::where('slug', $parent)->value('id') : null,
                'sort' => $sort++,
                'is_visible' => true,
            ]);
        }
        foreach (Category::get(['id', 'slug', 'name']) as $category) {
            $this->categories[$category->slug] = $category->id;
            $this->categoryNames[self::key($category->name)] = $category->id;
        }
    }

    // ------------------------------------------------------------------ lista del proveedor

    private function supplierRow(int $number, array $cells, array $map): void
    {
        $row = SupplierPriceList::row($cells, $map);
        if ($row === null) {
            return;
        }
        // Sin remates ni caja abierta: la fila no se sube (lo que ya exista lo oculta el ajuste, ver hideOutlet).
        // También por el SKU (OB…/REM…) y el texto: «CAJA ABIERTA DESCONTINUADA …» llega como «Descontinuado».
        if (! $this->includeOutlet && (in_array($row['condition'], self::OUTLET, true)
            || Product::looksOutlet($row['sku'], $row['name'] ?? null, $row['condition'] ?? null))) {
            $this->summary['outlet_skipped']++;

            return;
        }
        // Viene en la lista (aunque la fila tenga un error): no se oculta.
        $this->seen[$row['sku']] = true;
        $this->summary['rows']++;
        if ($row['price'] === null || $row['price'] < 0) {
            $this->error($number, $row['sku'], 'El precio no es un número válido.');

            return;
        }
        $row['price'] = $this->withMarkup($row['price']);

        $product = Product::withTrashed()->where('sku', $row['sku'])->first();
        if ($product?->trashed()) {
            $this->summary['archived']++;

            return;
        }

        if (! $product) {
            $categoryId = $this->categories[$row['category']] ?? null;
            if (! $categoryId) {
                // Si alguien borró o cambió esa categoría en el portal, el producto se agrega igual en "Otros accesorios".
                $categoryId = $this->categories['otros-accesorios'] ?? null;
                $this->missing[$row['category']] = ($this->missing[$row['category']] ?? 0) + 1;
            }
            if (! $categoryId) {
                $this->error($number, $row['sku'], "La categoría «{$row['category']}» no existe.");

                return;
            }
            $product = new Product(['sku' => $row['sku']]);
            $slot = Category::find($categoryId)?->builder_slot;
            $product->fill(SpecExtractor::merge($product, SpecExtractor::extract($slot ?? '', $row['name'])));
            $product->fill([
                'name' => $row['name'],
                'category_id' => $categoryId,
                'brand_id' => $row['brand'] !== '' ? $this->brandId($row['brand']) : null,
                'price' => $row['price'],
                'price_mode' => 'show',
                'stock' => $row['stock'],
                'stock_24h' => $row['stock_24h'],
                'is_published' => $row['published'],
                'short_description' => $row['condition'] !== 'Nuevo' ? $row['condition'] : null,
                'warranty_months' => $row['warranty_months'],
            ]);
            $this->create($product);

            return;
        }

        // Volvió a venir en la lista: se quita la marca y, si lo habíamos ocultado nosotros, se publica otra vez.
        $product->price_list_missing_since = null;
        if ($product->hidden_by_price_list) {
            $product->is_published = true;
            $product->hidden_by_price_list = false;
            $this->summary['restored']++;
            if (count($this->summary['restored_examples']) < 15) {
                $this->summary['restored_examples'][] = ['sku' => $product->sku, 'name' => $product->name];
            }
        }
        $oldPrice = $product->price;
        $product->price = $row['price'];
        $product->stock = $row['stock'];
        $product->stock_24h = $row['stock_24h'];
        if ($row['warranty_months'] !== null) {
            $product->warranty_months = $row['warranty_months'];
        }
        // La nota de condición viene de la lista; una nota escrita a mano no se pisa.
        $note = (string) $product->short_description;
        $isLabel = $note === '' || in_array($note, SupplierPriceList::CONDITION_LABELS, true);
        if ($row['condition'] !== 'Nuevo' && $isLabel) {
            $product->short_description = $row['condition'];
        } elseif ($row['condition'] === 'Nuevo' && $note !== '' && $isLabel) {
            $product->short_description = null;
        }
        $this->update($product, $oldPrice, $product->getOriginal('cost'));
    }

    // ------------------------------------------------------------------ Excel del portal

    private function portalRow(int $number, array $cells, array $map): void
    {
        $get = fn (string $key) => isset($map[$key]) ? trim((string) ($cells[$map[$key]] ?? '')) : null;
        $sku = $get('SKU') ?? '';
        if ($sku === '') {
            $filled = array_filter($cells, fn ($v) => trim((string) $v) !== '');
            if ($filled) {
                $this->summary['rows']++;
                $this->error($number, '', 'Falta el SKU.');
            }

            return;
        }
        // Sin remates ni caja abierta: tampoco se actualizan desde el Excel del portal.
        if (! $this->includeOutlet && (Product::looksOutlet($sku, $get('PRODUCTO'), null)
            || Product::withTrashed()->where('sku', $sku)->value('is_outlet'))) {
            $this->summary['outlet_skipped']++;

            return;
        }
        $this->summary['rows']++;

        // Valores de la fila: solo las columnas que vienen y no están vacías.
        $values = [];
        $problems = [];
        if (($name = $get('PRODUCTO')) !== null && $name !== '') {
            $values['name'] = mb_substr($name, 0, 250);
        }
        $money = function (string $key, string $field, string $label) use ($get, &$values, &$problems) {
            $raw = $get($key);
            if ($raw === null || $raw === '') {
                return;
            }
            $n = SupplierPriceList::number($raw);
            if ($n === null || $n < 0) {
                $problems[] = "{$label} «{$raw}» inválido";
            } else {
                $values[$field] = round($n, 2);
            }
        };
        $money('PRECIO CON IVA', 'price', 'precio');
        if (isset($values['price'])) {
            $values['price'] = $this->withMarkup($values['price']);
        }
        if ($get('COSTO') !== null && $get('COSTO') !== '' && ! $this->canCost) {
            $this->note('El costo no se cambió: tu usuario no puede ver ni editar costos.');
        } elseif ($this->canCost) {
            $money('COSTO', 'cost', 'costo');
            $currency = $get('MONEDA');
            if ($currency !== null && $currency !== '') {
                if (in_array(Str::upper($currency), ['MXN', 'USD'], true)) {
                    $values['cost_currency'] = Str::upper($currency);
                } else {
                    $problems[] = "moneda «{$currency}» (usa MXN o USD)";
                }
            }
        }
        $mode = $get('PRECIO EN TIENDA');
        if ($mode !== null && $mode !== '') {
            $m = self::key($mode);
            if ($m === 'COTIZAR') {
                $values['price_mode'] = 'quote';
            } elseif ($m === 'VISIBLE') {
                $values['price_mode'] = 'show';
            } else {
                $problems[] = '«Precio en tienda» debe ser Visible o Cotizar';
            }
        }
        foreach (['EXISTENCIA' => 'stock', 'LLEGA EN 24 H' => 'stock_24h', 'GARANTIA (MESES)' => 'warranty_months'] as $key => $field) {
            $v = $get($key);
            if ($v === null || $v === '') {
                continue;
            }
            if (is_numeric($v) && (float) $v >= 0) {
                $values[$field] = (int) $v;
            } else {
                $problems[] = mb_strtolower($key)." «{$v}» inválida";
            }
        }
        foreach (['PUBLICADO' => 'is_published', 'DESTACADO' => 'is_featured'] as $key => $field) {
            $v = $get($key);
            if ($v === null || $v === '') {
                continue;
            }
            $flag = self::flag($v);
            if ($flag === null) {
                $problems[] = mb_strtolower($key)." «{$v}» (usa Sí o No)";
            } else {
                $values[$field] = $flag;
            }
        }
        $categoryName = $get('CATEGORIA');
        if ($categoryName !== null && $categoryName !== '') {
            $id = $this->categoryNames[self::key($categoryName)] ?? $this->categories[Str::slug($categoryName)] ?? null;
            if ($id) {
                $values['category_id'] = $id;
            } else {
                $problems[] = "la categoría «{$categoryName}» no existe";
            }
        }
        if ($problems) {
            $this->error($number, $sku, 'Revisa: '.implode(', ', $problems).'. La fila no se aplicó.');

            return;
        }

        $product = Product::withTrashed()->with(['category:id,name', 'brand:id,name'])->where('sku', $sku)->first();
        if ($product?->trashed()) {
            $this->summary['archived']++;

            return;
        }
        // Mismo nombre que ya tiene (aunque haya otra categoría con ese nombre): no se mueve.
        if ($product && isset($values['category_id']) && self::key((string) $product->category?->name) === self::key((string) $categoryName)) {
            unset($values['category_id']);
        }
        $brand = $get('MARCA');
        if ($brand !== null && $brand !== '' && self::key((string) $product?->brand?->name) !== self::key($brand)) {
            $values['brand_id'] = $this->brandId($brand);
        }

        if (! $product) {
            if (empty($values['name']) || empty($values['category_id'])) {
                $this->error($number, $sku, 'Producto nuevo sin nombre o sin categoría válida.');

                return;
            }
            $product = new Product(['sku' => $sku]);
            $slot = Category::find($values['category_id'])?->builder_slot;
            $product->fill(SpecExtractor::merge($product, SpecExtractor::extract($slot ?? '', $values['name'])));
            $hasPrice = ($values['price'] ?? 0) > 0;
            $product->fill($values + [
                'price_mode' => $hasPrice ? 'show' : 'quote',
                'stock' => 0,
                'stock_24h' => 0,
            ]);
            if (! array_key_exists('is_published', $values)) {
                $product->is_published = $hasPrice && ($product->stock + $product->stock_24h) > 0;
            }
            $this->create($product);

            return;
        }

        $oldPrice = $product->price;
        $oldCost = $product->cost;
        $product->fill($values);
        $this->update($product, $oldPrice, $oldCost);
    }

    /**
     * Lo que no vino en la lista del proveedor: se oculta de la tienda lo publicado y se marca la fecha para avisar en
     * cotizaciones. Si la lista trae menos de la mitad del catálogo, parece incompleta y no se oculta nada.
     */
    private function hideMissing(): void
    {
        if ($this->seen === []) {
            return;
        }
        $candidates = Product::where('keep_without_price_list', false)->get(['id', 'sku', 'name', 'is_published', 'price_list_missing_since', 'short_description', 'is_outlet']);
        if (! $this->includeOutlet) {
            // Los remates y cajas abiertas ya se trataron aparte; no cuentan para «lista incompleta».
            $candidates = $candidates->reject(fn (Product $p) => self::isOutlet($p));
        }
        $missing = $candidates->reject(fn (Product $p) => isset($this->seen[$p->sku]));
        if ($missing->isEmpty()) {
            return;
        }
        if (count($this->seen) < $candidates->count() * 0.5) {
            $this->note('No se ocultó nada: esta lista trae '.count($this->seen).' productos y el catálogo tiene '.$candidates->count()
                .'; parece incompleta. Sube la lista completa del proveedor para ocultar lo que ya no maneja.');

            return;
        }
        $published = $missing->where('is_published', true);
        $this->summary['hidden'] = $published->count();
        $this->summary['hidden_examples'] = $published->take(15)->map(fn (Product $p) => ['sku' => $p->sku, 'name' => $p->name])->values()->all();
        foreach ($published->pluck('id')->chunk(500) as $ids) {
            Product::whereIn('id', $ids->all())->update(['is_published' => false, 'hidden_by_price_list' => true]);
        }
        foreach ($missing->whereNull('price_list_missing_since')->pluck('id')->chunk(500) as $ids) {
            Product::whereIn('id', $ids->all())->update(['price_list_missing_since' => now()->toDateString()]);
        }
    }

    /**
     * Sin remates ni caja abierta: cuenta los publicados que dejarán de verse. Ya no se despublican uno por uno (antes
     * no volvían al cambiar de opinión): los oculta el ajuste «outlet_visible» en todas las vistas públicas.
     */
    private function hideOutlet(): void
    {
        $outlet = Product::where('is_published', true)
            ->get(['id', 'sku', 'name', 'short_description', 'is_outlet'])->filter(fn (Product $p) => self::isOutlet($p));
        $this->summary['outlet_hidden'] = $outlet->count();
        $this->summary['outlet_examples'] = $outlet->take(15)->map(fn (Product $p) => ['sku' => $p->sku, 'name' => $p->name])->values()->all();
    }

    private static function isOutlet(Product $product): bool
    {
        return (bool) $product->is_outlet || Product::looksOutlet($product->sku, $product->name, $product->short_description);
    }

    private static function flag(string $value): ?bool
    {
        return match (self::key($value)) {
            'SI', 'S', 'YES', 'TRUE', 'VERDADERO', '1', 'X' => true,
            'NO', 'N', 'FALSE', 'FALSO', '0' => false,
            default => null,
        };
    }

    // ------------------------------------------------------------------ guardar

    private function create(Product $product): void
    {
        $product->slug = $this->uniqueSlug($product->name, $product->sku);
        $product->cost_currency ??= 'MXN';
        $product->save();
        $this->summary['created']++;
        if (count($this->summary['new_examples']) < 10) {
            $this->summary['new_examples'][] = ['sku' => $product->sku, 'name' => $product->name,
                'price' => $product->price === null ? null : (float) $product->price, 'published' => (bool) $product->is_published]
                + $this->margin($product->price);
        }
    }

    private function update(Product $product, mixed $oldPrice, mixed $oldCost): void
    {
        if (! $product->isDirty()) {
            $this->summary['unchanged']++;

            return;
        }
        $product->save();
        $this->summary['updated']++;
        $priceChanged = (float) $oldPrice !== (float) $product->price || ($oldPrice === null) !== ($product->price === null);
        $costChanged = (float) $oldCost !== (float) $product->cost || ($oldCost === null) !== ($product->cost === null);
        if ($priceChanged || $costChanged) {
            PriceChange::create(['product_id' => $product->id, 'user_id' => $this->user->id, 'old_price' => $oldPrice,
                'new_price' => $product->price, 'old_cost' => $oldCost, 'new_cost' => $product->cost]);
        }
        if ($priceChanged) {
            $this->summary['price_changes']++;
            if (count($this->summary['price_examples']) < 15) {
                $this->summary['price_examples'][] = ['sku' => $product->sku, 'name' => $product->name,
                    'old' => $oldPrice === null ? null : (float) $oldPrice, 'new' => $product->price === null ? null : (float) $product->price]
                    + $this->margin($product->price);
            }
        }
    }

    private function brandId(string $name): int
    {
        if ($this->brands === []) {
            foreach (Brand::get(['id', 'name', 'slug']) as $brand) {
                $this->brands['slug:'.$brand->slug] = $brand->id;
                $this->brands['name:'.self::key($brand->name)] ??= $brand->id;
            }
        }
        $slug = Str::slug($name);

        return $this->brands['name:'.self::key($name)]
            ?? $this->brands['slug:'.$slug]
            ??= Brand::firstOrCreate(['slug' => $slug], ['name' => $name])->id;
    }

    private function uniqueSlug(string $name, string $sku): string
    {
        $slug = Str::slug(Str::limit($name, 90, ''));

        // Remates y cajas abiertas repiten nombre: el SKU completo lo hace único.
        return Product::withTrashed()->where('slug', $slug)->exists() ? $slug.'-'.Str::slug($sku) : $slug;
    }

    private function error(int $row, string $sku, string $message): void
    {
        $this->summary['errors']++;
        if (count($this->summary['error_list']) < 30) {
            $this->summary['error_list'][] = ['row' => $row, 'sku' => $sku, 'message' => $message];
        }
    }

    private function note(string $message): void
    {
        if (! in_array($message, $this->summary['notes'], true)) {
            $this->summary['notes'][] = $message;
        }
    }
}

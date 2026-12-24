<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Setting;
use App\Support\BuilderSpecs;
use App\Support\Hardware\Icecat;
use App\Support\Hardware\IcecatCoverage;
use App\Support\Hardware\IcecatSpecs;
use App\Support\PendingSpecs;
use Illuminate\Console\Command;

class EnrichIcecat extends Command
{
    protected $signature = 'catalogo:icecat {--slot=*} {--limit=} {--imagenes} {--simular} {--refrescar} {--reintentar-errores} {--pendientes} {--max-segundos=240}';

    protected $description = 'Completa fichas e imágenes con Open Icecat respetando datos manuales';

    public function handle(Icecat $icecat): int
    {
        $slots = $this->option('slot');
        if (array_diff($slots, array_keys(BuilderSpecs::SCHEMAS))) {
            $this->error('Slot desconocido.');

            return self::FAILURE;
        }
        $limit = $this->option('limit');
        if ($limit !== null && (filter_var($limit, FILTER_VALIDATE_INT) === false || (int) $limit < 1)) {
            $this->error('El límite debe ser un entero mayor que cero.');

            return self::FAILURE;
        }
        $seconds = filter_var($this->option('max-segundos'), FILTER_VALIDATE_INT);
        if ($seconds === false || $seconds < 1) {
            $this->error('El tiempo máximo debe ser un entero mayor que cero.');

            return self::FAILURE;
        }
        if (! config('services.icecat.username')) {
            $this->warn('Configura ICECAT_USERNAME para consultar Open Icecat.');

            return self::SUCCESS;
        }
        $deadline = microtime(true) + $seconds;
        $icecat->startRun($deadline);
        $retryErrors = (bool) $this->option('reintentar-errores');
        $images = (bool) $this->option('imagenes');
        $query = Product::with(['category', 'brand', 'images'])->when($slots, fn ($q) => $q->whereHas('category', fn ($q) => $q->whereIn('builder_slot', $slots)))->orderBy('id');
        $products = (clone $query)->get();
        $products = $products->sortBy(fn (Product $p) => [
            $retryErrors ? $icecat->oldestRetryableError($p) : 0,
            match (true) {
                $p->is_published && ($p->stock + $p->stock_24h) > 0 && $p->images->isEmpty() => 0,
                ($p->stock + $p->stock_24h) > 0 => 1,
                $p->is_published => 2,
                default => 3,
            },
            $p->id,
        ]);
        $counts = $previews = [];
        $processed = 0;
        foreach ($products as $product) {
            if (! $icecat->hasTime() || ($limit !== null && $processed >= (int) $limit)) {
                break;
            }
            if (($this->option('pendientes') || $retryErrors)
                && ! $icecat->isPending($product, $images, $retryErrors)) {
                continue;
            }
            $processed++;
            $slot = $product->category?->builder_slot;
            $brand = $product->brand?->name ?? 'Sin marca';
            $key = $slot.'|'.$brand;
            $counts[$key] ??= [$slot ?? 'Catálogo', $brand, 0, 0, 0, 0, 0, 0, 0, 0];
            $result = $icecat->find($product, (bool) $this->option('refrescar'), $retryErrors);
            foreach ($result['attempts'] as $attempt) {
                if ($attempt['code'] !== 200) {
                    $counts[$key][match ($attempt['code']) {
                        403 => 4, 404 => 5, default => 6
                    }]++;
                }
            }
            if ($result['attempts'] === []) {
                $counts[$key][6]++;
            }
            if ($result['data'] !== null) {
                $counts[$key][$result['method'] === 'gtin' ? 2 : 3]++;
                $oldSpecs = $product->specs ?? [];
                if ($slot && ! filled($product->model)) {
                    $product->model = Icecat::modelName($result['data']);
                    $product->model_source = 'icecat';
                    $product->modelFromIcecat = true;
                }
                $oldSources = $product->spec_sources ?? [];
                $product->fill($slot
                    ? IcecatSpecs::merge($product, IcecatSpecs::map($slot, $result['data']))
                    : IcecatSpecs::generic($product, $result['data']));
                foreach ($product->specs as $field => $value) {
                    if (($product->spec_sources[$field] ?? null) === 'icecat' && (! array_key_exists($field, $oldSpecs) || $oldSpecs[$field] !== $value || ($oldSources[$field] ?? null) !== 'icecat')) {
                        $counts[$key][7]++;
                    }
                }
                $counts[$key][8] += count($product->spec_conflicts ?? []);
                if (! $this->option('simular')) {
                    if ($product->isDirty()) {
                        $product->save();
                    }
                    if ($images) {
                        $counts[$key][9] += $icecat->addImages($product, $result['data']);
                    }
                } else {
                    $previews[$product->id] = $product;
                    if (! $slot) {
                        $this->line(json_encode(['id' => $product->id, 'name' => $product->name, 'method' => $result['method'], 'icecat' => $result['data']['GeneralInfo']['Title'] ?? null, 'specs' => $product->specs, 'short_description' => $product->short_description], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                    }
                }
            }
        }
        $this->table(['Slot', 'Marca', 'GTIN', 'N.º parte', '403', '404', 'Otros / sin código', 'Campos', 'Conflictos', 'Imágenes'], array_values($counts));
        $pending = [];
        foreach ($query->lazy(200) as $persisted) {
            $product = $previews[$persisted->id] ?? $persisted;
            if ($product->category?->builder_slot && ! $product->specsVerified()) {
                $pending[] = [$product->id, $product->sku, $product->name, $product->category->builder_slot, $product->brand?->name ?? '', implode('|', $product->estimatedSpecs()), json_encode($product->spec_conflicts ?? [], JSON_UNESCAPED_UNICODE)];
            }
        }
        $icecat->writePending($pending);
        $this->info('Pendientes: '.count($pending).'. CSV: storage/app/icecat/pendientes.csv');
        if ($this->option('simular')) {
            $this->warn('Simulación: no se guardaron productos ni imágenes ni se revisaron equipos. La caché y el CSV sí se actualizaron.');
        } else {
            $progress = IcecatCoverage::refresh($icecat);
            Setting::updateOrCreate(['key' => 'icecat_last_run'], ['value' => json_encode([
                ...$progress, 'date' => now()->toIso8601String(), 'processed' => $processed,
                'found' => array_sum(array_column($counts, 2)) + array_sum(array_column($counts, 3)),
                'fields' => array_sum(array_column($counts, 7)), 'photos' => array_sum(array_column($counts, 9)),
            ], JSON_THROW_ON_ERROR)]);
            if (! $this->option('pendientes')) {
                $this->call('equipos:revisar');
            }
            PendingSpecs::forgetCounts();
        }

        return self::SUCCESS;
    }
}

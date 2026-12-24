<?php

namespace App\Console\Commands;

use App\Models\Build;
use App\Models\ProductImage;
use App\Support\Branding;
use App\Support\ImageVariants;
use Illuminate\Console\Command;

class GenerateImageVariants extends Command
{
    protected $signature = 'imagenes:variantes {--limit=25 : Máximo de originales pendientes por ejecución}';

    protected $description = 'Genera tamaños WebP junto a las fotos existentes, sin modificar la base de datos';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        if ($limit === false) {
            $this->error('El límite debe ser un entero entre 1 y 500.');

            return self::FAILURE;
        }
        Branding::generateHeaderVariants();
        if (! function_exists('imagewebp')) {
            $this->warn('GD no tiene WebP; se conservan las imágenes originales.');

            return self::SUCCESS;
        }
        $processed = 0;
        $created = 0;
        foreach ([ProductImage::query()->select('id', 'path')->lazyById(), Build::query()->whereNotNull('image')->select('id', 'image')->lazyById()] as $images) {
            foreach ($images as $image) {
                $path = $image->path ?? $image->image;
                if (! $path || ! ImageVariants::pending($path)) {
                    continue;
                }
                $processed++;
                if (ImageVariants::generate($path)) {
                    $created++;
                } else {
                    $this->warn('No se pudo generar una foto; se conserva su original.');
                }
                if ($processed >= $limit) {
                    break 2;
                }
            }
        }
        $this->info("Originales procesados: {$processed}; con variantes: {$created}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Catalog\PriceListImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Productos → "Subir Excel de precios": revisar (no guarda nada) y aplicar el mismo archivo.
 * El archivo se guarda entre los dos pasos en storage/app/private/imports/{token}.xlsx.
 */
class PriceImportController extends Controller
{
    private const DIR = 'imports';

    public function preview(Request $r): JsonResponse
    {
        $data = $r->validate([
            'file' => ['required', 'file', 'max:10240'],
            'markup' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'hide_missing' => ['nullable', 'boolean'],
            'include_outlet' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Elige el archivo de Excel.',
            'file.max' => 'El archivo pesa más de 10 MB.',
            'markup.numeric' => 'La ganancia debe ser un número (por ejemplo 20).',
            'markup.min' => 'La ganancia no puede ser negativa.',
            'markup.max' => 'La ganancia no puede ser mayor a 500 %.',
        ]);
        $file = $r->file('file');
        if (Str::lower($file->getClientOriginalExtension()) !== 'xlsx') {
            return response()->json(['message' => 'Sube un archivo .xlsx. Si es .xls o .csv, ábrelo en Excel y guárdalo como "Libro de Excel (.xlsx)".'], 422);
        }

        $this->forgetOld();
        $token = Str::random(40);
        $file->storeAs(self::DIR, $token.'.xlsx', 'local');
        // La ganancia se guarda con la revisión: al aplicar se usa exactamente la que se revisó.
        Storage::disk('local')->put(self::DIR.'/'.$token.'.json', json_encode([
            'markup' => isset($data['markup']) && (float) $data['markup'] > 0 ? (float) $data['markup'] : null,
            // Ocultar lo que no venga en la lista del proveedor (por omisión sí).
            'hide_missing' => $r->boolean('hide_missing', true),
            // Subir remates y caja abierta (por omisión sí); con «no» también se ocultan los que ya existan.
            'include_outlet' => $r->boolean('include_outlet', true),
        ]));

        return $this->run($r, $token, false);
    }

    public function apply(Request $r): JsonResponse
    {
        $data = $r->validate(['token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/']]);
        if (! Storage::disk('local')->exists(self::DIR.'/'.$data['token'].'.xlsx')) {
            return response()->json(['message' => 'La revisión ya expiró. Vuelve a subir el archivo.'], 422);
        }

        return $this->run($r, $data['token'], true);
    }

    private function run(Request $r, string $token, bool $apply): JsonResponse
    {
        $disk = Storage::disk('local');
        $relative = self::DIR.'/'.$token.'.xlsx';
        $options = self::DIR.'/'.$token.'.json';
        $saved = $disk->exists($options) ? (json_decode((string) $disk->get($options), true) ?: []) : [];
        $markup = $saved['markup'] ?? null;
        $path = $disk->path($relative);
        try {
            $summary = (new PriceListImport($r->user(), $markup === null ? null : (float) $markup, (bool) ($saved['hide_missing'] ?? true), (bool) ($saved['include_outlet'] ?? true)))->run($path, $apply);
        } catch (RuntimeException $e) {
            $disk->delete([$relative, $options]);

            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $disk->delete([$relative, $options]);
            Log::error('Importar Excel de precios', ['error' => $e->getMessage(), 'user' => $r->user()->id]);

            return response()->json(['message' => 'No se pudo leer el Excel: '.$e->getMessage()], 422);
        }

        if ($apply) {
            $disk->delete([$relative, $options]);
            Log::info('Excel de precios aplicado', ['user' => $r->user()->id] + array_intersect_key($summary,
                array_flip(['format', 'rows', 'created', 'updated', 'price_changes', 'unchanged', 'archived', 'errors', 'markup', 'hidden', 'restored', 'outlet_skipped', 'outlet_hidden'])));
        }

        return response()->json(['token' => $apply ? null : $token, 'summary' => $summary]);
    }

    /** Las revisiones que nadie aplicó se borran al día siguiente. */
    private function forgetOld(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files(self::DIR) as $file) {
            if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }
}

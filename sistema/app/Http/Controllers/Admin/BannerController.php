<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BannerRequest;
use App\Models\Banner;
use App\Support\WebpImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Publicidad del sitio (carrusel, ventana al entrar y franja antes del pie). La administran dueño y vendedores. */
class BannerController extends Controller
{
    public function index(): Response
    {
        $order = array_keys(Banner::PLACEMENTS);

        return Inertia::render('admin/Banners', [
            'banners' => Banner::orderBy('sort')->orderBy('id')->get()
                ->sortBy(fn (Banner $banner) => array_search($banner->placement, $order, true))->values(),
            'placements' => Banner::PLACEMENTS,
            'pages' => Banner::PAGES,
            'frequencies' => Banner::FREQUENCIES,
            'shapes' => Banner::SHAPES,
        ]);
    }

    public function store(BannerRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $data['image'] = $request->hasFile('image') ? WebpImage::store($request->file('image'), 'banners', 2400) : null;
        unset($data['remove_image']);
        if ($request->hasFile('image_mobile')) {
            $data['image_mobile'] = WebpImage::store($request->file('image_mobile'), 'banners', 1200);
        }
        unset($data['remove_video']);
        $data['video'] = $request->hasFile('video') ? $this->storeVideo($request) : null;
        $data['sort'] = (int) Banner::placement($data['placement'] ?? 'carousel')->max('sort') + 1;
        $banner = Banner::create($data);

        if ($request->expectsJson()) {
            return response()->json(['id' => $banner->id]);
        }

        return back()->with('success', 'Anuncio agregado.');
    }

    /** Se envía por POST (multipart) para poder reemplazar imágenes. */
    public function update(BannerRequest $request, Banner $banner): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        unset($data['remove_image']);
        foreach (['image' => 2400, 'image_mobile' => 1200] as $field => $size) {
            unset($data[$field]); // sin archivo nuevo se conserva el actual
            if ($request->hasFile($field)) {
                // Sin archivo anterior no hay nada que borrar (delete('') intentaría borrar la carpeta).
                Storage::disk('uploads')->delete(array_filter([$banner->{$field}]));
                $data[$field] = WebpImage::store($request->file($field), 'banners', $size);
            }
        }
        // «Quitar la imagen» (anuncio solo de video): se borran la de escritorio y la de celular.
        if ($request->boolean('remove_image') && ! $request->hasFile('image')) {
            Storage::disk('uploads')->delete(array_filter([$banner->image, $banner->image_mobile]));
            $data['image'] = null;
            $data['image_mobile'] = null;
        }
        // Video: uno nuevo reemplaza al anterior; «Quitar video» lo borra y deja solo la imagen.
        unset($data['remove_video'], $data['video']);
        if ($request->hasFile('video') || $request->boolean('remove_video')) {
            Storage::disk('uploads')->delete(array_filter([$banner->video]));
            $data['video'] = $request->hasFile('video') ? $this->storeVideo($request) : null;
        }
        // Al cambiar de ubicación, el anuncio pasa al final de la nueva.
        if (isset($data['placement']) && $data['placement'] !== $banner->placement) {
            $data['sort'] = (int) Banner::placement($data['placement'])->max('sort') + 1;
        }
        $banner->update($data);

        if ($request->expectsJson()) {
            return response()->json(['id' => $banner->id]);
        }

        return back()->with('success', 'Anuncio guardado.');
    }

    /** El video se guarda tal cual (MP4 o WebM); el nombre es aleatorio para que no se repita. */
    private function storeVideo(BannerRequest $request): string
    {
        $file = $request->file('video');
        $extension = $file->getMimeType() === 'video/webm' ? 'webm' : 'mp4';

        return $file->storeAs('banners', Str::uuid().'.'.$extension, 'uploads');
    }

    /** Sube o baja el anuncio dentro de su misma ubicación. */
    public function move(Request $request, Banner $banner): RedirectResponse|JsonResponse
    {
        $direction = $request->integer('direction') < 0 ? -1 : 1;
        $banners = Banner::placement($banner->placement)->orderBy('sort')->orderBy('id')->get()->values();
        $from = $banners->search(fn (Banner $b) => $b->id === $banner->id);
        $to = max(0, min($banners->count() - 1, $from + $direction));
        $moved = $banners->splice($from, 1)->first();
        $banners->splice($to, 0, [$moved]);
        $banners->each(fn (Banner $b, int $i) => $b->update(['sort' => $i]));

        return $request->expectsJson() ? response()->json(['id' => $banner->id]) : back();
    }

    public function destroy(Request $request, Banner $banner): RedirectResponse|JsonResponse
    {
        Storage::disk('uploads')->delete(array_filter([$banner->image, $banner->image_mobile, $banner->video]));
        $banner->delete();

        return $request->expectsJson() ? response()->json(['id' => $banner->id]) : back()->with('success', 'Anuncio eliminado.');
    }
}

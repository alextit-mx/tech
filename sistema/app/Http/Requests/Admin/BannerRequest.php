<?php

namespace App\Http\Requests\Admin;

use App\Models\Banner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-products') ?? false;
    }

    public function rules(): array
    {
        return [
            // Imagen, video o ambos: al crear se exige al menos uno; al editar lo revisa after().
            'image' => [$this->route('banner') ? 'nullable' : 'required_without:video', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'image_mobile' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            // 20 MB: el límite de subida del hosting (public/.user.ini).
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:20480'],
            'remove_video' => ['sometimes', 'boolean'],
            'remove_image' => ['sometimes', 'boolean'],
            'alt' => ['required', 'string', 'max:160'],
            'link' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'show_text' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            // Opcionales: activar/desactivar desde la lista solo manda lo básico y conserva lo demás.
            'placement' => ['sometimes', Rule::in(array_keys(Banner::PLACEMENTS))],
            'pages' => ['sometimes', Rule::in(array_keys(Banner::PAGES))],
            'delay_seconds' => ['sometimes', 'integer', 'between:0,30'],
            'duration_seconds' => ['sometimes', 'integer', 'between:0,60'],
            'frequency' => ['sometimes', Rule::in(array_keys(Banner::FREQUENCIES))],
            'shape' => ['sometimes', Rule::in(array_keys(Banner::SHAPES))],
        ];
    }

    /** Al editar no puede quedar sin imagen y sin video. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $banner = $this->route('banner');
            if (! $banner instanceof Banner) {
                return;
            }
            $image = $this->hasFile('image') || ($banner->image && ! $this->boolean('remove_image'));
            $video = $this->hasFile('video') || ($banner->video && ! $this->boolean('remove_video'));
            if (! $image && ! $video) {
                $validator->errors()->add('image', 'El anuncio necesita una imagen o un video.');
            }
        }];
    }

    public function messages(): array
    {
        return ['image.required_without' => 'Sube una imagen o un video.'];
    }

    public function attributes(): array
    {
        return [
            'image' => 'imagen', 'image_mobile' => 'imagen para celular', 'video' => 'video', 'alt' => 'descripción', 'ends_at' => 'fin',
            'show_text' => 'mostrar texto', 'placement' => 'ubicación', 'pages' => 'páginas',
            'delay_seconds' => 'segundos antes de aparecer', 'duration_seconds' => 'segundos visible', 'frequency' => 'frecuencia',
        ];
    }
}

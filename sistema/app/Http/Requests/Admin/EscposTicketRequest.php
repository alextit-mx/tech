<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class EscposTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sell') ?? false;
    }

    public function rules(): array
    {
        return ['ancho' => ['sometimes', 'required', 'in:58,80'], 'cajon' => ['sometimes', 'required', 'boolean']];
    }

    public function attributes(): array
    {
        return ['ancho' => 'ancho del ticket', 'cajon' => 'apertura del cajón'];
    }
}

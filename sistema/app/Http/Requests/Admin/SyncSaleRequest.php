<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SyncSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sell');
    }

    public function rules(): array
    {
        return ['sales' => ['required', 'array', 'min:1', 'max:50'], 'sales.*' => ['required', 'array'],
            'sales.*.client_uuid' => ['required', 'uuid'],
            'sales.*.user_id' => ['required', 'integer', 'exists:users,id']];
    }

    public function attributes(): array
    {
        return ['sales' => 'ventas', 'sales.*.client_uuid' => 'identificador de venta', 'sales.*.user_id' => 'vendedor'];
    }
}

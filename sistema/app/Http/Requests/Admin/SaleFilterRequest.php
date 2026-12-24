<?php

namespace App\Http\Requests\Admin;

use App\Support\Sat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaleFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sell');
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'seller' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', Rule::in(['completed', 'cancelled'])],
            'method' => ['nullable', Rule::in(array_keys(Sat::PAYMENT_FORMS))],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'customer_id' => 'cliente', 'quote_id' => 'cotización', 'discount' => 'descuento',
            'items' => 'partidas', 'items.*.description' => 'descripción', 'items.*.quantity' => 'cantidad',
            'items.*.unit_price' => 'precio con IVA', 'items.*.serials' => 'series', 'items.*.serials.*' => 'serie',
            'payments' => 'pagos', 'payments.*.method' => 'forma de pago', 'payments.*.amount' => 'importe aplicado',
            'payments.*.received' => 'efectivo recibido', 'payments.*.reference' => 'referencia',
            'opening_amount' => 'fondo inicial', 'counted_amount' => 'efectivo contado', 'notes' => 'notas',
            'type' => 'tipo de movimiento', 'amount' => 'importe', 'reason' => 'motivo', 'cancel_reason' => 'motivo de cancelación',
            'from' => 'fecha inicial', 'to' => 'fecha final', 'seller' => 'vendedor', 'status' => 'estado', 'method' => 'forma de pago',
        ];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Models\Sale;
use App\Support\Sat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sell');
    }

    public function rules(): array
    {
        if (is_string($this->input('client_uuid')) && Str::isUuid($this->input('client_uuid'))) {
            $existing = Sale::where('client_uuid', $this->input('client_uuid'))->first();
            if ($existing) {
                abort_unless($existing->user_id === $this->user()->id, 403);

                return ['client_uuid' => ['required', 'uuid']];
            }
        }

        return [
            'client_uuid' => ['nullable', 'uuid'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'quote_id' => ['nullable', 'exists:quotes,id'],
            'confirm_resale' => ['sometimes', 'boolean'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.brand' => ['nullable', 'string', 'max:255'],
            'items.*.model' => ['nullable', 'string', 'max:255'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
            'items.*.warranty' => ['nullable', 'string', 'max:255'],
            'items.*.serials' => ['nullable', 'array', 'max:999'],
            'items.*.serials.*' => ['nullable', 'string', 'max:80'],
            'payments' => ['required', 'array', 'min:1', 'max:20'],
            'payments.*.method' => ['required', Rule::in(array_keys(Sat::PAYMENT_FORMS))],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.received' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'client_uuid' => 'identificador de venta', 'public_token' => 'token del ticket', 'offline_ref' => 'folio provisional',
            'offline_at' => 'fecha de venta sin conexión', 'cash_session_id' => 'caja', 'items.*.list_price' => 'precio de lista',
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

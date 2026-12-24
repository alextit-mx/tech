<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-settings') ?? false;
    }

    public function attributes(): array
    {
        return ['assistant_knowledge' => 'información para el asistente', 'location_name' => 'nombre de la sucursal', 'phone' => 'teléfono', 'ticket_codepage' => 'página de códigos', 'cash_drawer_enabled' => 'apertura del cajón', 'ticket_width' => 'ancho del ticket', 'ticket_footer' => 'pie del ticket', 'ticket_auto_print' => 'impresión automática', 'outlet_visible' => 'remates y caja abierta'];
    }

    public function rules(): array
    {
        return ['assistant_knowledge' => 'sometimes|nullable|string|max:6000', 'assistant_model' => 'sometimes|nullable|in:'.implode(',', array_keys(config('services.openai.models', []))),
            'assistant_reasoning' => 'sometimes|nullable|in:minimal,low,medium', 'assistant_max_words' => 'sometimes|nullable|integer|min:40|max:200',
            'assistant_questions' => 'sometimes|nullable|integer|min:0|max:3', 'assistant_options' => 'sometimes|nullable|integer|min:1|max:3',
            'assistant_tone' => 'sometimes|nullable|in:cercano,formal,gamer', 'ticket_codepage' => 'sometimes|required|in:1252,850,858', 'cash_drawer_enabled' => 'sometimes|required|boolean', 'ticket_width' => 'sometimes|required|in:80,58', 'ticket_footer' => 'sometimes|nullable|string|max:2000', 'ticket_auto_print' => 'sometimes|required|boolean', 'outlet_visible' => 'sometimes|required|boolean', 'exchange_rate' => 'required|numeric|min:0.01', 'quote_validity_days' => 'required|integer|min:1', 'business_name' => 'required|string', 'location_name' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:40', 'legal_name' => 'nullable|string', 'rfc' => 'nullable|string', 'address' => 'nullable|string', 'whatsapp' => 'nullable|string', 'email' => 'nullable|email', 'website' => 'nullable|string', 'bank_details' => 'nullable|string', 'warranty_terms' => 'nullable|string', 'quote_terms' => 'nullable|string'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'phone', 'email', 'rfc', 'notes', 'kind', 'company', 'position', 'legal_name', 'tax_regime', 'cfdi_use', 'tax_zip', 'street', 'ext_number', 'int_number', 'neighborhood', 'city', 'state', 'zip', 'address_notes'];

    protected $attributes = ['kind' => 'mostrador'];

    public function addressLine(): string
    {
        return implode(', ', array_filter([
            trim(implode(' ', array_filter([$this->street, $this->ext_number, $this->int_number ? 'Int. '.$this->int_number : null]))),
            $this->neighborhood, $this->city, $this->state, $this->zip ? 'CP '.$this->zip : null,
        ]));
    }

    public static function generalPublic(bool $refresh = false): self
    {
        $existing = self::where('rfc', 'XAXX010101000')->where('kind', 'mostrador')->first();
        if ($existing && ! $refresh) {
            return $existing;
        }
        $zip = setting('tax_zip');
        if (! filled($zip)) {
            preg_match('/\b(?:C\.?\s*P\.?|código postal)\s*:?\s*(\d{5})\b/iu', (string) setting('address'), $matches);
            $zip = $matches[1] ?? null;
        }

        return self::updateOrCreate(['rfc' => 'XAXX010101000', 'kind' => 'mostrador'], [
            'name' => 'Público en general',
            'legal_name' => 'PUBLICO EN GENERAL', 'tax_regime' => '616', 'cfdi_use' => 'S01',
            'tax_zip' => filled($zip) ? $zip : null, 'phone' => null, 'email' => null,
        ]);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class)->latest();
    }

    /** Deja solo los 10 dígitos del teléfono (quita +52, espacios y guiones). */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return $digits === '' ? null : substr($digits, -10);
    }

    /** Busca por teléfono o crea el cliente; actualiza nombre y correo si llegan. */
    public static function fromContact(string $name, string $phone, ?string $email = null): self
    {
        $customer = self::firstOrNew(['phone' => self::normalizePhone($phone)]);
        $customer->name = $name;
        $customer->email = $email ?: $customer->email;
        $customer->save();

        return $customer;
    }
}

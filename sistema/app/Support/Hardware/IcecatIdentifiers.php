<?php

namespace App\Support\Hardware;

use App\Models\Product;

class IcecatIdentifiers
{
    public static function gtin(string $sku): ?string
    {
        $sku = preg_replace('/[\p{Z}\x{200B}\x{FEFF}]+/u', '', trim($sku));
        $digits = preg_replace('/^[a-z]+/i', '', $sku ?? '');
        if (preg_match('/^[0-9]{11}$/D', $digits)) {
            // Algunas altas del mayorista pierden el cero inicial del UPC.
            $digits = '0'.$digits;
        }
        if (! preg_match('/^(?:[0-9]{8}|[0-9]{12,14})$/D', $digits)) {
            return null;
        }
        $sum = 0;
        foreach (str_split(strrev($digits)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 ? 3 : 1);
        }

        return $sum % 10 === 0 && trim($digits, '0') !== '' ? $digits : null;
    }

    public static function part(Product $product): ?array
    {
        $brand = self::brand($product);
        if ($brand === null) {
            return null;
        }

        $name = preg_replace('/\s+(?:(?:garant[ií]a(?:\s+direct[ao])?|directo)\s+con\s+(?:el\s+)?fabricante)\b.*$/iu', '', $product->name);
        $name = self::normalize($name ?? $product->name, $brand);
        if (preg_match('~\b(?:P\s*/\s*N|N[ÚU]MERO DE PARTE|PART NUMBER|SKU)\s*[:#=]?\s*(?<part>[a-z0-9][a-z0-9._/+()-]*)~iu', $name, $match)
            && self::looksLikePart($match['part'], explicit: true)) {
            return ['Brand' => $brand, 'ProductCode' => $match['part']];
        }
        if (strcasecmp($brand, 'Gamdias') === 0
            && preg_match('/\b(?:GD|AU)-[a-z0-9-]+(?: [a-z0-9-]+){0,5}$/iD', $name, $match)
            && preg_match('/[0-9]/', $match[0])) {
            return ['Brand' => $brand, 'ProductCode' => $match[0]];
        }
        if ($brand === 'XPG' && preg_match('~\b[a-z]{3,}-[a-z]{2,5}C(?:WW|US|ES)(?:/[a-z]{2,5}C(?:WW|US|ES))?$~iD', $name, $match)) {
            return ['Brand' => $brand, 'ProductCode' => $match[0]];
        }
        foreach (array_reverse(preg_split('/\s+/u', $name)) as $token) {
            $part = self::normalize($token, $brand);
            if (self::looksLikePart($part)) {
                return ['Brand' => $brand, 'ProductCode' => $part];
            }
        }

        return null;
    }

    private static function brand(Product $product): ?string
    {
        $brand = trim($product->brand?->name ?? '');
        $key = mb_strtolower($brand);
        $candidates = $brand === '' ? config('icecat.brands_from_name', []) : config('icecat.sub_brands', [])[$key] ?? [];
        foreach ($candidates as $candidate) {
            if (preg_match('/(?<![\p{L}0-9])'.preg_quote($candidate, '/').'(?![\p{L}0-9])/iu', $product->name)) {
                return $candidate;
            }
        }

        return $brand === '' ? null : (config('icecat.brand_aliases', [])[$key] ?? $brand);
    }

    private static function normalize(string $value, string $brand): string
    {
        $value = str_replace(["\u{200B}", "\u{FEFF}", '‐', '‑', '–', '—', '−'], ['', '', '-', '-', '-', '-', '-'], $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = preg_replace('~(?<=[a-z0-9])(?:\s+([-/.])\s*|([-/.])\s+)(?=[a-z0-9])~i', '$1$2', trim($value));
        if (strcasecmp($brand, 'Corsair') === 0) {
            $value = preg_replace('~(?<=\d-NA)/RF\b~i', '', $value);
        }

        $value = trim($value, ' ,;:#!*[]{}"\'');
        if (str_starts_with($value, '(') && str_ends_with($value, ')')) {
            $value = substr($value, 1, -1);
        }

        return rtrim($value, './-');
    }

    private static function looksLikePart(string $value, bool $explicit = false): bool
    {
        if (! preg_match('~^[a-z0-9][a-z0-9._/+()-]{2,47}[a-z0-9+)]$~iD', $value)
            || (! $explicit && ! preg_match('/[0-9]/', $value))) {
            return false;
        }

        if ($explicit || preg_match('/^(?:\d{5,}(?:-\d{2,}){1,3}|\d{4}(?:-\d{2,}){2,3})$/D', $value)) {
            return true;
        }

        return preg_match('/[a-z]/i', $value) && ! preg_match('~^(?:
            (?:\d+(?:[.,]\d+)?(?:[x-]\d+(?:[.,]\d+)?)*(?:[KMGT]B(?:/S)?|[KMG]?HZ|[KM]?BPS|MM|CM|FEET|PPM|DPI|DBI|PZS?|PZAS?|FPS|MP|K|W|V|VA|AH|MS|C|M|G))|
            (?:\d{3,4}X\d{3,4}|\d+RPM|\d*X?(?:G|SO)?DDR[2-7](?:X)?|2[.]5G|M[.]2|[345]G|[WX]\d{2}H?|V\d+|(?:USB|HDMI|SATA|PCI-?E|NVME|GEN|WIFI|BT)[-\d.]+[a-z]?|
            (?:LGA|AM|FM|TR)[- ]?\d+(?:/(?:LGA|AM|FM|TR)?\d+)*|[a-z]?ATX\d*|\d+PLUS)
        )$~ixD', $value);
    }
}

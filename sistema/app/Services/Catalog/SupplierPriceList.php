<?php

namespace App\Services\Catalog;

/**
 * Reglas de la lista de precios del proveedor (Excel: ID | PRODUCTO | PRECIO | CENTRO | 24H).
 *
 * Es la misma conversión que herramientas/lista_precios.py (condición, garantía, categoría, marca, nombre legible y
 * regla de publicado), en PHP para poder subir el Excel desde el portal. Si cambias una regla, cámbiala en los dos.
 */
final class SupplierPriceList
{
    public const HEADERS = ['ID', 'PRODUCTO', 'PRECIO', 'CENTRO', '24H'];

    public const CONDITION_LABELS = ['Caja abierta', 'Remate', 'Descontinuado'];

    private const CONDITIONS = [
        ['^(CAJA ABIERTA)\s+', 'Caja abierta'],
        ['^(REMATES?)\s+', 'Remate'],
        ['^(DESCONTINUAD[OA]|DESC)\s+', 'Descontinuado'],
        ['^(ARCH\d+)\s+', 'Remate'],
    ];

    /** Categoría por tipo de producto (primera coincidencia gana). */
    private const RULES = [
        ['^PC GAMER|^EQUIPO GAMER', 'pcs-armadas'],
        ['^(TARJETA DE VIDEO|TARJETA GRAFICA|TARJETA DE V\b)', 'tarjetas-de-video'],
        ['^(TARJETA DE RED|TARJETA WI-?FI|ADAPTADOR (USB )?(WI-?FI|INALAMBRICO|DE RED)|ADAPTADOR TPLINK|ROUTER|SWITCH|ACCESS POINT|REPETIDOR|EXTENSOR)', 'redes'],
        ['^(MOTHER|MB|TARJETA MADRE)\b', 'tarjetas-madre'],
        ['^PROCESADOR\b', 'procesadores'],
        ['^(RAM|MEMORIA RAM)\b.*\b(SO-?DIMM|SO-?DDR\d?|LAPTOP|NOTEBOOK|LAP)\b', 'memoria-laptop'],
        ['^(RAM|MEMORIA RAM)\b', 'memoria-ram'],
        ['^(MEMORIA (USB|MICRO|SD|FLASH)|USB\b|(SSD|DD|DISCO DURO) EXTERNO|ENCLOUSURE|GABINETE PARA DISCO|CASE\b)', 'almacenamiento-externo-y-usb'],
        ['^(SSD|DD|DISCO DURO|M\.2)\b', 'almacenamiento'],
        ['^FUENTE\b', 'fuentes-de-poder'],
        ['^(ENFRIAMIENTO|DISIPADOR)\b', 'enfriamiento'],
        ['^(VENTILADOR|PASTA|KIT (DE )?\d? ?VENTILADOR)', 'ventiladores-y-pasta-termica'],
        ['^(GABINETE|GABIENTE)\b', 'gabinetes'],
        ['^(MONITOR)\b', 'monitores'],
        ['^(MOUSEPAD|MOUSE PAD|ALFOMBRA)', 'mousepads'],
        ['^MOUSE\b', 'mouse'],
        ['^(KIT (DE )?TECLADO|TECLADO)', 'teclados'],
        ['^(DIADEMA|AUDIFONOS|AURICULARES)', 'audifonos'],
        ['^(SILLA|SILLON)', 'sillas'],
        ['^ESCRITORIO', 'escritorios'],
        ['^(CONTROL|VOLANTE|GAMEPAD|JOYSTICK)', 'controles'],
        ['^CONSOLA', 'consolas'],
        ['^(WEBCAM|CAPTURADORA|MICROFONO)', 'webcams-y-streaming'],
        ['^(BOCINA|BARRA DE SONIDO|BARRA)', 'bocinas'],
        ['^(TONER|TAMBOR|FUSOR|UNIDAD DE IMAGEN)', 'toner'],
        ['^(TINTA|CARTUCHO|BOTELLA)', 'tintas'],
        ['^(MULTIFUNCIONAL|IMPRESORA|MINIPRINTER|PLOTTER)', 'impresoras'],
        ['^(ESCANER|ESCANNER)', 'escaneres'],
        ['^(CINTA|BOBINA|ROTULADOR|ETIQUETA|PAPEL)', 'cintas-y-etiquetas'],
        ['^(NOBREAK|NO BREAK|REGULADOR|POWER BANK|BATERIA|CARGADOR|TIRA|SUPRESOR)', 'energia-no-break-y-reguladores'],
        ['^(CABLES?|ADAPTADOR|CONECTOR|CONVERTIDOR|DOCKING|DOKING|DIVISOR|JACK|EXTENSI[OÓ]N|CLAVIJA|HUB)', 'cables-y-adaptadores'],
        ['^(CAMARA|KIT DVR|DVR|NVR|VIDEOPORTERO|CERRADURA|SENSOR|DETECTOR|CANDADO|KIT \d+ CAMARAS)', 'seguridad-y-videovigilancia'],
        ['^LAPTOP', 'laptops'],
        ['^(TABLET|TABLETA)', 'tablets'],
        ['^(AIO|ALL IN ONE)', 'all-in-one'],
        ['^(MINI PC|MINI\b|BRIX|PC\b|CPU\b|SERVIDOR|EQUIPO)', 'computadoras-de-escritorio'],
        ['^(PROYECTOR|PANTALLA|SMART TV|TV\b|TVBOX|PRESENTADOR)', 'proyectores-y-pantallas'],
        ['^(LICENCIA|LIC\b|ANTIVIRUS|SOFTWARE)', 'software-y-licencias'],
        ['^(MOCHILA|FUNDA|MALETIN|BOLSA)', 'mochilas-y-fundas'],
    ];

    private const FALLBACK = 'otros-accesorios';

    /** "KIT" y "BUNDLE" se clasifican por lo que traen. */
    private const KEYWORD_RULES = [
        ['\bLAPTOP\b', 'laptops'], ['\b(MINI PC|NUC)\b', 'computadoras-de-escritorio'], ['\bAIO\b', 'all-in-one'],
        ['\bTECLADO\b', 'teclados'], ['\bMOUSE\b', 'mouse'], ['\bVENTILADOR', 'ventiladores-y-pasta-termica'],
        ['\b(DVR|CAMARA)', 'seguridad-y-videovigilancia'], ['\bRAM\b|\bDDR[45]\b', 'memoria-ram'],
        ['\b(DIADEMA|AUDIFONO)', 'audifonos'], ['\bBOCINA', 'bocinas'], ['\bTINTA', 'tintas'],
    ];

    private const BRANDS = 'ACER ACTECK ADATA AMD AOC APC ASROCK ASUS BALAM BENQ BIOSTAR BROTHER CANON CORSAIR COUGAR CRUCIAL CYBERPOWER
DAHUA DELL DEEPCOOL DLINK D-LINK EPSON EVGA GAMDIAS GHIA GIGABYTE HIKVISION HP HUAWEI HYPERX HYTE INTEL KINGSTON KODAK
KOBLENZ KYOCERA LENOVO LEXAR LEXMARK LG LINKSYS LOGITECH MANHATTAN MICROSOFT MIKROTIK MSI NACEB NEXXT NINTENDO NZXT
OCELOT PATRIOT PHILIPS PNY RAZER REDRAGON RICOH SAMSUNG SANDISK SEAGATE SMARTBITT SONY STEREN TEAMGROUP TECHZONE
THERMALTAKE TOSHIBA TPLINK TP-LINK UBIQUITI VIEWSONIC VORAGO XEROX XPG XZEAL YEYIAN ZEBRA HISENSE TCL WESTERN XIAOMI
APPLE SMARTEK COMPLET ISB VICA FORZA KSTAR INTELLINET EZVIZ PERFECT LOOSAFE TOPSKY GAMEFACTOR GAME HIKSEMI KASPERSKY
ESET NORTON MCAFEE LIAN SEASONIC SUPERFLOWER ANTEC FRACTAL SPEEDLINK TRUST GETTTECH NAXA BLACKPCS JBL HAVIT
MARVO ZOTAC SAPPHIRE POWERCOLOR XFX PALIT PNY INNO3D ARCTIC NOCTUA BEQUIET SCYTHE TEROS ACERPREDATOR KLIPXTREME
KLIP EASY YEALINK POLY GRANDSTREAM CISCO ARUBA TENDA MERCUSYS CUDY QIAN WD';

    private const TWO_WORD_BRANDS = ['COOLER MASTER' => 'Cooler Master', 'GAME FACTOR' => 'Game Factor', 'PERFECT CHOICE' => 'Perfect Choice',
        'SOLA BASIC' => 'Sola Basic', 'WESTERN DIGITAL' => 'Western Digital', 'LIAN LI' => 'Lian Li',
        'BE QUIET' => 'be quiet!', 'KLIP XTREME' => 'Klip Xtreme', 'TRIPP LITE' => 'Tripp Lite', 'SUPER FLOWER' => 'Super Flower'];

    private const BRAND_CASE = ['TPLINK' => 'TP-Link', 'TP-LINK' => 'TP-Link', 'DLINK' => 'D-Link', 'D-LINK' => 'D-Link', 'WD' => 'Western Digital',
        'HYPERX' => 'HyperX', 'XPG' => 'XPG', 'AMD' => 'AMD', 'MSI' => 'MSI', 'HP' => 'HP', 'LG' => 'LG', 'AOC' => 'AOC', 'APC' => 'APC',
        'ASUS' => 'ASUS', 'PNY' => 'PNY', 'ISB' => 'ISB', 'TCL' => 'TCL', 'JBL' => 'JBL', 'XFX' => 'XFX', 'EVGA' => 'EVGA',
        'NZXT' => 'NZXT', 'ADATA' => 'ADATA', 'HYTE' => 'HYTE', 'ESET' => 'ESET', 'BEQUIET' => 'be quiet!', 'GAMEFACTOR' => 'Game Factor'];

    private const KEEP_UPPER = ['SSD', 'RAM', 'USB', 'HDMI', 'RGB', 'ARGB', 'ATX', 'MATX', 'ITX', 'GB', 'TB', 'MB', 'PC', 'AMD', 'HP', 'LED',
        'IPS', 'VA', 'TN', 'FHD', 'QHD', 'UHD', 'HD', '4K', 'OLED', 'WIFI', 'NVME', 'SATA', 'PCIE', 'DDR4', 'DDR5',
        'GPU', 'CPU', 'AIO', 'LCD', 'DVR', 'NVR', 'POE', 'VGA', 'DP', 'TV', 'RTX', 'GTX', 'RX', 'UPS', 'ARC', 'NFC',
        'AC', 'AX', 'LAN', 'WAN', 'MHZ', 'HZ', 'W', 'ML', 'XL', 'XXL', 'BT', 'IR', 'PTZ', 'SD', 'MSI', 'LG',
        'TPLINK', 'XPG', 'NZXT', 'ADATA', 'HYTE', 'ASUS', 'AOC', 'APC', 'EVGA', 'ROG', 'TUF', 'OEM', 'PLUS'];

    private const LOWER = ['DE', 'DEL', 'PARA', 'CON', 'Y', 'EL', 'LA', 'LOS', 'LAS', 'EN', 'POR', 'SIN', 'A', 'O', 'AL', 'E'];

    private const PLATFORMS = ['AMD', 'INTEL', 'NVIDIA'];

    /** Regex de Python a PCRE: \b y \w con Unicode, como `re` de Python con texto. */
    private static function rx(string $pattern): string
    {
        return '/(*UCP)'.str_replace('/', '\/', $pattern).'/u';
    }

    /**
     * Una fila del Excel ya normalizada, o null si se salta (sin ID o sin descripción, como el script).
     *
     * @param  list<string>  $cells
     * @param  array<string, int>  $idx  encabezado => índice de columna
     * @return array{sku: string, name: string, warranty_months: int|null, brand: string, category: string, price: float|null, stock: int, stock_24h: int, published: bool, condition: string}|null
     */
    public static function row(array $cells, array $idx): ?array
    {
        $cell = fn (string $name) => trim((string) ($cells[$idx[$name]] ?? ''));
        $raw = preg_replace('/\s+/u', ' ', mb_strtoupper($cell('PRODUCTO')));
        if ($cell('ID') === '' || trim($raw) === '') {
            return null;
        }

        [$condition, $text] = ['Nuevo', trim($raw)];
        foreach (self::CONDITIONS as [$pattern, $label]) {
            if (preg_match(self::rx($pattern), $text)) {
                [$condition, $text] = [$label, preg_replace(self::rx($pattern), '', $text)];
            }
        }
        [$months, $text] = self::warranty($text);

        $price = self::number($cell('PRECIO'));
        $centro = (int) (self::number($cell('CENTRO')) ?? 0);
        $h24 = (int) (self::number($cell('24H')) ?? 0);
        // Redondeo como round() de Python (sobre el valor binario exacto): 628.155 → 628.15. Con round() de PHP
        // saldría 628.16 y la misma lista marcaría cambios de un centavo en precios ya importados.
        $price = $price === null ? null : (float) sprintf('%.2f', $price);

        return [
            'sku' => $cell('ID'),
            'name' => mb_substr(self::pretty($text), 0, 250),
            'warranty_months' => $months,
            'brand' => self::brand($text),
            'category' => self::category($text),
            'price' => $price,
            'stock' => $centro,
            'stock_24h' => $h24,
            // En la tienda solo lo que hay en el local o llega en 24 h, y con precio.
            'published' => ($price ?? 0) > 0 && ($centro + $h24) > 0,
            'condition' => $condition,
        ];
    }

    /** Número de una celda ("1234.5", "1,234.50", "$1,234.50"); vacío → 0 como el script; inválido → null. */
    public static function number(string $value): ?float
    {
        $s = str_replace(['$', ' ', "\u{00A0}", 'MXN', 'mxn'], '', trim($value));
        if ($s === '') {
            return 0.0;
        }
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    /** @return array{0: int|null, 1: string} */
    public static function warranty(string $text): array
    {
        if (preg_match(self::rx('\s*(\d+)\s?M(?:ESES)? (?:DE )?GARANT[IÍ]A\b.*$'), $text, $m, PREG_OFFSET_CAPTURE)) {
            return [(int) $m[1][0], substr($text, 0, $m[0][1])];
        }

        return [null, preg_replace(self::rx('\s*SIN GARANT[IÍ]A\b.*$'), '', $text)];
    }

    public static function category(string $text): string
    {
        foreach ([...self::RULES, ...self::KEYWORD_RULES] as [$pattern, $slug]) {
            if (preg_match(self::rx($pattern), $text)) {
                return $slug;
            }
        }

        return self::FALLBACK;
    }

    public static function brand(string $text): string
    {
        foreach (self::TWO_WORD_BRANDS as $two => $canon) {
            if (preg_match(self::rx('\b'.$two.'\b'), $text)) {
                return $canon;
            }
        }
        static $brands = null;
        $brands ??= array_flip(preg_split('/\s+/', self::BRANDS));
        preg_match_all('/[A-Z0-9\-]+/', $text, $m);
        $found = array_values(array_filter($m[0], fn ($t) => isset($brands[$t])));
        $maker = '';
        foreach ($found as $t) {
            if (! in_array($t, self::PLATFORMS, true)) {
                $maker = $t;
                break;
            }
        }
        $maker = $maker !== '' ? $maker : ($found[0] ?? '');

        return $maker === '' ? '' : (self::BRAND_CASE[$maker] ?? self::capitalize($maker));
    }

    /** "MOUSE LOGITECH G502 HERO NEGRO" → "Mouse Logitech G502 Hero Negro". */
    public static function pretty(string $text): string
    {
        $out = [];
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $i => $w) {
            $hasDigit = (bool) preg_match('/\d/u', $w);
            if (str_contains($w, '-') && ! $hasDigit) {
                $out[] = implode('-', array_map(
                    fn ($p) => in_array($p, self::KEEP_UPPER, true) || mb_strlen($p) <= 2 ? $p : self::capitalize($p),
                    explode('-', $w),
                ));
            } elseif ($hasDigit || in_array($w, self::KEEP_UPPER, true) || (mb_strlen($w) <= 2 && ! in_array($w, self::LOWER, true))) {
                $out[] = $w;
            } elseif (in_array($w, self::LOWER, true) && $i > 0) {
                $out[] = mb_strtolower($w);
            } else {
                $out[] = self::capitalize($w);
            }
        }

        return implode(' ', $out);
    }

    /** Como str.capitalize() de Python: primera letra mayúscula y el resto minúsculas. */
    private static function capitalize(string $w): string
    {
        return mb_strtoupper(mb_substr($w, 0, 1)).mb_strtolower(mb_substr($w, 1));
    }
}

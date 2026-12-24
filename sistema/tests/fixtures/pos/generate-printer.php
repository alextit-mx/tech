<?php

use App\Support\Escpos\Printer;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$results = [];
foreach ([58, 80] as $width) {
    foreach (['1252', '850', '858'] as $page) {
        $printer = new Printer($width, $page);
        $printer->align(1)->bold(true)->line('Tech Computer')->bold(false)->align(0)->separator()
            ->line('ñ á é í ó ú ü ¿ ¡ $ × · — –')
            ->line('Descripción suficientemente larga para ocupar varias líneas en ambos papeles')
            ->pair('Efectivo recibido', '$20,000.00')->pair('Cambio', '$2,729.83');
        $results["$width-$page"] = base64_encode($printer->finish(true));
    }
}
echo json_encode($results, JSON_PRETTY_PRINT)."\n";

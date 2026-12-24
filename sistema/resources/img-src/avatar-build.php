<?php

/*
 * Genera las imágenes del avatar del asistente (tarjeta de video con cara) desde los PNG originales:
 *   frente y espalda a 320 px (se muestran a ≤160 px, 2× para pantallas retina) y los dos ventiladores recortados
 *   en círculo para girarlos encima del frente. Uso: php resources/img-src/avatar-build.php (desde sistema/).
 * Si cambia el personaje, ajusta FANS: centro de cada maza y radio de las aspas en el PNG de 1254 px.
 */

const SIZE = 320;
const FANS = ['a' => [471, 537, 180], 'b' => [909, 565, 152]];

$dir = __DIR__;
$out = dirname(__DIR__, 2).'/public/img/avatar';
@mkdir($out, 0755, true);

function canvas(int $w, int $h): GdImage
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));

    return $im;
}

function scaled(GdImage $src, int $w, int $h): GdImage
{
    $dst = canvas($w, $h);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

    return $dst;
}

foreach (['front', 'back'] as $side) {
    $src = imagecreatefrompng("$dir/avatar-$side.png");
    imagewebp(scaled($src, SIZE, SIZE), "$out/$side.webp", 86);
}

$front = imagecreatefrompng("$dir/avatar-front.png");
$manifest = [];
foreach (FANS as $name => [$cx, $cy, $r]) {
    $size = $r * 2;
    $disk = canvas($size, $size);
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $dx = $x - $r + 0.5;
            $dy = $y - $r + 0.5;
            $d = sqrt($dx * $dx + $dy * $dy);
            if ($d > $r) {
                continue;
            }
            $c = imagecolorsforindex($front, imagecolorat($front, $cx - $r + $x, $cy - $r + $y));
            $edge = max(0, min(1, ($r - $d) / 3)); // borde suave para que el disco no tenga dientes al girar
            imagesetpixel($disk, $x, $y, imagecolorallocatealpha($disk, $c['red'], $c['green'], $c['blue'], (int) round(127 - (127 - $c['alpha']) * $edge)));
        }
    }
    $px = (int) round($size * SIZE / imagesx($front));
    imagewebp(scaled($disk, $px, $px), "$out/fan-$name.webp", 88);
    // Posición en % del cuadro del avatar (centro de la maza y diámetro), para el CSS.
    $manifest[$name] = ['x' => round($cx / imagesx($front) * 100, 2), 'y' => round($cy / imagesy($front) * 100, 2), 'd' => round($size / imagesx($front) * 100, 2)];
}

echo json_encode($manifest, JSON_PRETTY_PRINT), PHP_EOL;
foreach (glob("$out/*.webp") as $file) {
    echo basename($file), ' ', filesize($file), " bytes\n";
}

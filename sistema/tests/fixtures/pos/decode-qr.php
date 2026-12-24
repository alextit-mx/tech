<?php

use chillerlan\QRCode\QRCode;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$raster = base64_decode(stream_get_contents(STDIN));
$header = unpack('vwidth/vheight', substr($raster, 4, 4));
$image = imagecreatetruecolor($header['width'] * 8, $header['height']);
$white = imagecolorallocate($image, 255, 255, 255);
$black = imagecolorallocate($image, 0, 0, 0);
imagefill($image, 0, 0, $white);
for ($y = 0; $y < $header['height']; $y++) {
    for ($block = 0; $block < $header['width']; $block++) {
        $byte = ord($raster[8 + $y * $header['width'] + $block]);
        for ($bit = 0; $bit < 8; $bit++) {
            if ($byte & (1 << (7 - $bit))) {
                imagesetpixel($image, $block * 8 + $bit, $y, $black);
            }
        }
    }
}
ob_start();
imagepng($image);
$png = ob_get_clean();
imagedestroy($image);
$result = (new QRCode)->readFromBlob($png);
echo json_encode(['url' => $result->data, 'ecc' => (string) $result->eccLevel]);

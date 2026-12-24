<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class Ticket
{
    public static function settings(): array
    {
        return [
            'width' => (string) setting('ticket_width', '80') === '58' ? 58 : 80,
            'footer' => (string) setting('ticket_footer', '¡Gracias por tu compra!'),
            'logo' => Branding::ticketLogo(),
        ];
    }

    public static function drawerEnabled(): bool
    {
        return filter_var(setting('cash_drawer_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function autoPrint(): bool
    {
        return filter_var(setting('ticket_auto_print', '0'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function qr(string $url): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            'drawLightModules' => true,
            'svgUseFillAttributes' => true,
            'svgAddXmlHeader' => false,
        ])))->render($url);
    }
}

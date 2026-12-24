<?php

namespace App\Support\Escpos;

use App\Models\CashSession;
use App\Models\Sale;
use App\Support\Branding;
use App\Support\Sat;
use App\Support\Ticket;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class TicketRenderer
{
    private function printer(int $width): Printer
    {
        $printer = new Printer($width, (string) setting('ticket_codepage', '1252'));
        $printer->align(1)->raw(base64_decode($this->logoRaster($width)));
        $printer->bold(true)->line((string) setting('business_name', 'Tech Computer'))->bold(false);
        foreach (['legal_name', 'rfc', 'address', 'phone'] as $key) {
            if ($value = setting($key)) {
                $printer->line($value);
            }
        }

        return $printer->align(0)->separator();
    }

    public function logoRaster(int $width): string
    {
        $source = imagecreatefromstring(file_get_contents(Branding::ticketLogoPath()));
        $dots = $width === 58 ? 384 : 576;
        $height = max(1, (int) round(imagesy($source) * $dots / imagesx($source)));
        $logo = imagecreatetruecolor($dots, $height);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 255, 255, 255));
        imagecopyresampled($logo, $source, 0, 0, 0, 0, $dots, $height, imagesx($source), imagesy($source));
        $raster = new Printer($width);
        $raster->raster($logo);
        imagedestroy($logo);
        imagedestroy($source);

        return base64_encode($raster->rasterBytes());

    }

    private function money(mixed $amount): string
    {
        return '$'.number_format((float) $amount, 2);
    }

    private function footer(Printer $printer, bool $drawer = false): string
    {
        $printer->separator()->align(1)->line(Ticket::settings()['footer']);

        return $printer->finish($drawer);
    }

    public function sale(Sale $sale, int $width, bool $drawer = false): string
    {
        $sale->loadMissing('items', 'payments', 'customer', 'user', 'warranty');
        $p = $this->printer($width);
        $p->bold(true)->line('VENTA '.$sale->folio)->bold(false)
            ->line($sale->created_at->format('d/m/Y H:i'))->line('Vendedor: '.$sale->user->name)->line('Cliente: '.$sale->customer->name);
        if ($sale->status === 'cancelled') {
            $p->bold(true)->line('VENTA CANCELADA')->bold(false);
        }
        $p->separator();
        foreach ($sale->items as $item) {
            $p->bold(true)->line($item->description)->bold(false)->pair($item->quantity.' x '.$this->money($item->unit_price), $this->money($item->total));
            $details = implode(' - ', array_filter([$item->sku, $item->brand, $item->model]));
            if ($details !== '') {
                $p->line($details);
            }
            if ($item->warranty) {
                $p->line('Garantía: '.$item->warranty);
            }
            foreach ($item->serials ?? [] as $serial) {
                if ($serial) {
                    $p->line('Serie: '.$serial);
                }
            }
            $p->line();
        }
        $p->separator();
        if ((float) $sale->discount > 0) {
            $p->pair('Descuento incluido', $this->money($sale->discount));
        }
        $p->pair('Subtotal', $this->money($sale->subtotal))->pair('IVA (16 %)', $this->money($sale->tax))
            ->bold(true)->line('TOTAL')->large(true)->line($this->money($sale->total), true)->large(false)->bold(false)
            ->line('Pesos mexicanos - Precios con IVA')->separator()->line('Pagos');
        foreach ($sale->payments as $payment) {
            $p->pair(Sat::PAYMENT_LABELS[$payment->method], $this->money($payment->amount));
            if ($payment->reference) {
                $p->line('Referencia: '.$payment->reference);
            }
            if ($payment->method === 'cash') {
                $p->pair('Efectivo recibido', $this->money($payment->received))->pair('Cambio', $this->money($payment->change));
            }
        }
        if ($sale->warranty) {
            $p->line('Garantía '.$sale->warranty->folio);
        }
        $p->align(1);
        $this->qr($p, url('/venta/'.$sale->public_token));
        $p->line('Consulta tu compra y garantía en línea');
        $canOpen = $drawer && Ticket::drawerEnabled() && $sale->status === 'completed'
            && $sale->payments->contains(fn ($payment) => $payment->method === 'cash' && (float) $payment->amount > 0);

        return $this->footer($p, $canOpen);
    }

    private function qr(Printer $printer, string $url): void
    {
        $matrix = (new QRCode(new QROptions(['eccLevel' => EccLevel::M, 'addQuietzone' => true, 'quietzoneSize' => 4])))
            ->addByteSegment($url)->getQRMatrix()->getMatrix(true);
        $count = count($matrix);
        $scale = max(1, intdiv(288, $count));
        $image = imagecreatetruecolor($count * $scale, $count * $scale);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $black = imagecolorallocate($image, 0, 0, 0);
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($image, $x * $scale, $y * $scale, ($x + 1) * $scale - 1, ($y + 1) * $scale - 1, $black);
                }
            }
        }
        $printer->raster($image);
        imagedestroy($image);
    }

    public function cash(CashSession $session, array $summary, int $width): string
    {
        $session->loadMissing('user', 'movements');
        $p = $this->printer($width);
        $p->bold(true)->line('CORTE DE CAJA #'.$session->id)->bold(false)->line('Vendedor: '.$session->user->name)
            ->line('Apertura: '.$session->opened_at->format('d/m/Y H:i'))->line('Cierre: '.$session->closed_at->format('d/m/Y H:i'))
            ->separator()->pair('Fondo inicial', $this->money($session->opening_amount))->line('Cobros por forma de pago');
        foreach (Sat::PAYMENT_LABELS as $method => $label) {
            $p->pair($label, $this->money($summary['payments'][$method]));
        }
        $p->line('Incluye cobros originales de ventas canceladas; los reembolsos se restan abajo.')->separator();
        foreach (['in' => 'Entradas', 'out' => 'Salidas', 'refund' => 'Reembolsos'] as $key => $label) {
            $p->pair($label, $this->money($summary[$key]));
        }
        $p->bold(true)->pair('Efectivo esperado', $this->money($session->expected_amount))->bold(false)
            ->pair('Efectivo contado', $this->money($session->counted_amount))->bold(true)->pair('Diferencia', $this->money($session->difference))->bold(false)
            ->line('Importes en MXN');
        foreach ($session->movements as $movement) {
            $label = ['in' => 'Entrada', 'out' => 'Salida', 'refund' => 'Reembolso', 'drawer' => 'Cajón'][$movement->type];
            $p->pair($label.' '.$movement->created_at->format('H:i'), $this->money($movement->amount))->line($movement->reason);
        }
        if ($session->notes) {
            $p->line($session->notes);
        }

        return $this->footer($p);
    }
}

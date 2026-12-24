<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class Pdf
{
    public static function uploadsImagePath(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk('uploads');
        foreach ([ImageVariants::path($path, 400), $path] as $candidate) {
            if ($disk->exists($candidate)) {
                return $disk->path($candidate);
            }
        }

        return null;
    }

    /** PDF tamaño carta con el logo disponible como $logo en la vista y "Página X de Y" abajo a la derecha. */
    public static function stream(string $view, array $data, string $filename): Response
    {
        $roots = array_unique([base_path(), public_path()]);
        $uploads = Storage::disk('uploads')->path('');
        if (! collect($roots)->contains(fn ($root) => $uploads === $root || str_starts_with($uploads, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR))) {
            $roots[] = $uploads;
        }

        $pdf = DomPdf::loadView($view, $data + ['logo' => Branding::pdfLogoPath()])
            ->setPaper('letter')
            ->setOption('chroot', array_values($roots))
            ->setOption('isFontSubsettingEnabled', true);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $width = $metrics->getTextWidth('Página 9 de 9', $font, 5);
        $canvas->page_text($canvas->get_width() - 34 - $width, $canvas->get_height() - 24.5, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 5, [0.53, 0.53, 0.53]);

        return $pdf->stream($filename);
    }
}

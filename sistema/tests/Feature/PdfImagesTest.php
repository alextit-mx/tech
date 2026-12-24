<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Pdf;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PdfImagesTest extends TestCase
{
    use RefreshDatabase;

    public static function logoLocations(): array
    {
        return ['logo público' => [false], 'logo en uploads externo' => [true]];
    }

    #[DataProvider('logoLocations')]
    public function test_pdf_embeds_images_with_public_directory_outside_the_app(bool $customLogo): void
    {
        $files = new Filesystem;
        $originalPublic = public_path();
        $temporary = sys_get_temp_dir().'/techcomputer-pdf-'.bin2hex(random_bytes(8));
        $previousWarnings = $GLOBALS['_dompdf_warnings'] ?? [];

        try {
            $files->makeDirectory($temporary.'/public_html/img/pdf', 0755, true);
            foreach (['ats-computer.png', 'pdf/stripes.svg', 'pdf/rule.svg'] as $image) {
                $files->copy($originalPublic.'/img/'.$image, $temporary.'/public_html/img/'.$image);
            }
            $this->app->usePublicPath($temporary.'/public_html');
            config(['filesystems.disks.uploads.root' => $temporary.'/uploads']);
            Storage::forgetDisk('uploads');

            if ($customLogo) {
                Storage::disk('uploads')->put('branding/test.png', $files->get($originalPublic.'/img/ats-computer.png'));
                Setting::updateOrCreate(['key' => 'logo_pdf'], ['value' => 'branding/test.png']);
            }

            $GLOBALS['_dompdf_warnings'] = [];
            $response = Pdf::stream('pdf.partials.top', [], 'imagenes.pdf');

            $this->assertStringStartsWith('%PDF-', $response->getContent());
            $this->assertStringContainsString('/Subtype /Image', $response->getContent());
            $this->assertSame([], $GLOBALS['_dompdf_warnings']);
        } finally {
            $this->app->usePublicPath($originalPublic);
            Storage::forgetDisk('uploads');
            $GLOBALS['_dompdf_warnings'] = $previousWarnings;
            $files->deleteDirectory($temporary);
        }
    }
}

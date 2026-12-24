<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class DeploymentPublicPathTest extends TestCase
{
    public static function publicRoots(): array
    {
        return [
            'sin configuración conserva public' => [false, null],
            'con marcador usa public_html' => [true, null],
            'ruta absoluta tiene prioridad sobre marcador' => [true, 'absolute'],
            'ruta relativa tiene prioridad sobre marcador' => [true, 'relative'],
            'ruta configurada sin marcador' => [false, 'absolute'],
        ];
    }

    #[DataProvider('publicRoots')]
    public function test_bootstrap_selects_the_public_path_for_http_and_cli(bool $withMarker, ?string $configuredPath): void
    {
        $source = dirname(__DIR__, 2);
        $hosting = sys_get_temp_dir().'/techcomputer-public-'.bin2hex(random_bytes(8));
        $filesystem = new Filesystem;

        try {
            foreach (['techcomputer/bootstrap', 'techcomputer/app', 'techcomputer/public', 'public_html', 'techcomputer.com.mx'] as $directory) {
                $filesystem->makeDirectory($hosting.'/'.$directory, 0755, true);
            }

            $filesystem->copy($source.'/bootstrap/app.php', $hosting.'/techcomputer/bootstrap/app.php');
            $filesystem->copy($source.'/app/helpers.php', $hosting.'/techcomputer/app/helpers.php');

            if ($withMarker) {
                $filesystem->copy($source.'/deploy/public_html/.techcomputer-public', $hosting.'/public_html/.techcomputer-public');
            }

            if ($configuredPath !== null) {
                $path = $configuredPath === 'absolute' ? $hosting.'/techcomputer.com.mx' : '../techcomputer.com.mx';
                $filesystem->put($hosting.'/techcomputer/.techcomputer-public-path', $path."\n");
            }

            $app = require $hosting.'/techcomputer/bootstrap/app.php';
            $expected = $hosting.($configuredPath !== null ? '/techcomputer.com.mx' : ($withMarker ? '/public_html' : '/techcomputer/public'));

            $this->assertSame($expected, $app->publicPath());
            $this->assertSame($expected, $app->make('path.public'));
            $this->assertSame($expected.'/uploads', public_path('uploads'));

            $disks = require $source.'/config/filesystems.php';
            $this->assertSame($expected.'/uploads', $disks['disks']['uploads']['root']);
        } finally {
            $filesystem->deleteDirectory($hosting);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Support\Hardware\IcecatCoverage;
use Illuminate\Console\Command;

class IcecatCoverageReport extends Command
{
    protected $signature = 'catalogo:icecat-reporte';

    protected $description = 'Muestra la cobertura de fotos e Icecat por marca';

    public function handle(): int
    {
        $report = IcecatCoverage::latest();
        if ($report === null) {
            $this->info('El reporte estará disponible después de la primera corrida de catalogo:icecat.');

            return self::SUCCESS;
        }

        $this->info('Actualizado el '.$report['date']);
        $this->table(array_values(IcecatCoverage::COLUMNS), array_map(IcecatCoverage::values(...), $report['rows']));

        return self::SUCCESS;
    }
}

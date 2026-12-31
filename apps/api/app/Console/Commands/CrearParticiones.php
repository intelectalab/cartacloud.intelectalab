<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class CrearParticiones extends Command
{
    protected $signature = 'base:crear-particiones {--meses=3 : Meses que se preparan después del actual, de 1 a 24}';

    protected $description = 'Prepara las tablas de los próximos meses para ventas, movimientos de inventario y bitácora';

    public function handle(): int
    {
        $meses = filter_var($this->option('meses'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 24]]);
        if ($meses === false) {
            $this->fail('Indica en --meses un número de 1 a 24.');
        }
        $particiones = collect(DB::select('select particion, resultado from crear_particiones(?)', [$meses]))->groupBy('resultado');
        $creadas = $particiones->get('creada')?->pluck('particion');
        $this->info($creadas === null ? 'No hacía falta crear ninguna' : 'Creadas: '.$creadas->implode(', '));
        $ocupadas = $particiones->get('con_datos')?->pluck('particion');
        if ($ocupadas !== null) {
            $this->error('No se crearon porque ese mes ya tiene datos en la tabla general: '.$ocupadas->implode(', '));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

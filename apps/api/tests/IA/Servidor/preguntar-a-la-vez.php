<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Pos\Domain\IA\Uso;
use Pos\Infrastructure\IA\RespuestaDelProveedor;
use Tests\ConBaseDeDatos;
use Tests\IA\Servidor\Ia;

require __DIR__.'/../../../vendor/autoload.php';

[, $empresaId, $rechazos] = $argv;

(require __DIR__.'/../../../bootstrap/app.php')->make(Kernel::class)->bootstrap();
$protector = new class
{
    use ConBaseDeDatos;
};
$protector::exigirBaseDePruebas(DB::scalar('select current_database()'));

Tenancy::fijar((int) $empresaId);
Ia::falsa()->hace(function () use ($rechazos) {
    $limite = microtime(true) + 20;
    while (DB::table('ia_inferencia')->where('resultado', 'tope_alcanzado')->count() < (int) $rechazos) {
        if (microtime(true) > $limite) {
            throw new RuntimeException('Las otras llamadas no llegaron a tiempo.');
        }
        usleep(20_000);
    }

    return new RespuestaDelProveedor('{"texto":"listo"}', new Uso(100, 100));
});

echo Ia::preguntar('Hola', 1000)->estado->name;

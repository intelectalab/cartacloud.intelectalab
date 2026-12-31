<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Pos\Application\Permisos\AdministrarAsignaciones;
use Tests\ConBaseDeDatos;
use Tests\Permisos\Servidor\Equipo;

require __DIR__.'/../../../vendor/autoload.php';

[, $empresaId, $quien, $aQuien, $espera] = $argv;

(require __DIR__.'/../../../bootstrap/app.php')->make(Kernel::class)->bootstrap();
$protector = new class
{
    use ConBaseDeDatos;
};
$protector::exigirBaseDePruebas(DB::scalar('select current_database()'));

Tenancy::fijar((int) $empresaId);
$asignacion = Equipo::asignacion((int) $aQuien);
echo Equipo::como((int) $quien, fn () => DB::transaction(function () use ($asignacion, $espera) {
    app(AdministrarAsignaciones::class)->retirar($asignacion, 'prueba simultánea');
    if ($espera === 'espera') {
        fwrite(STDOUT, "dentro\n");
        $limite = microtime(true) + 10;
        while (! DB::scalar('select exists (select from pg_locks where not granted)')) {
            if (microtime(true) > $limite) {
                throw new RuntimeException('El otro retiro no llegó a tiempo.');
            }
            usleep(20_000);
        }
    }
})), "\n";

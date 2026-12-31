<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/suscripciones_y_pronostico.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT SELECT, INSERT ON suscripcion_cambio, nucleo.operador_accion TO cartacloud_app;
            GRANT SELECT, INSERT, UPDATE ON resumen_dueno, feriado, alerta_local TO cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Las suscripciones y sus cambios no se revierten.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/sitio_y_equipo_interno.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT SELECT, INSERT, UPDATE ON nucleo.operador, nucleo.operador_sesion, nucleo.operador_enlace, prospecto, sitio_documento TO cartacloud_app;
            GRANT SELECT, INSERT ON prospecto_nota, sitio_cambio TO cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('El sitio y sus interesados no se revierten.');
    }
};

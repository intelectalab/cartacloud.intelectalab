<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/acceso.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT USAGE ON SCHEMA nucleo TO cartacloud_app;
            GRANT SELECT, INSERT, UPDATE ON nucleo.cuenta, nucleo.membresia, nucleo.sesion, nucleo.enlace_de_acceso TO cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Las cuentas y sesiones no se revierten.');
    }
};

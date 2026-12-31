<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/ia.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT SELECT, INSERT, UPDATE ON nucleo.ia_clave TO cartacloud_app;
            GRANT SELECT, INSERT ON nucleo.ia_modelo, nucleo.ia_tope_plan TO cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('La configuración de IA no se revierte: se perdería la clave guardada.');
    }
};

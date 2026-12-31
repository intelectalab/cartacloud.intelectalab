<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/correo.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON nucleo.correo_conexion, nucleo.correo_envio TO cartacloud_app;');
    }

    public function down(): void
    {
        throw new RuntimeException('El correo no se revierte: se perderían la conexión guardada y el registro de envíos.');
    }
};

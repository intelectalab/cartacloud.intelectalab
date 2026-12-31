<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/configuracion_y_personalizacion.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON personalizacion TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('La configuración no se revierte: se perdería lo que eligió cada empresa.');
    }
};

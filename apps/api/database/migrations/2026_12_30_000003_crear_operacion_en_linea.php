<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/operacion_en_linea.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON operacion_en_linea TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('La tabla operacion_en_linea no se revierte: guarda qué operaciones ya se hicieron.');
    }
};

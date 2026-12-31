<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/nodo_local.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON nodo_codigo, nodo_orden TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('El programa del local no se revierte: se perdería quién lo registró y qué se imprimió.');
    }
};

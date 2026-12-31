<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/personal.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT SELECT, INSERT ON costo_hora TO cartacloud_app;
            REVOKE UPDATE ON liquidacion, liquidacion_linea FROM cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('El personal no se revierte: se perderían marcas y liquidaciones.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/alerta_de_precio.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('La alerta de precio no se revierte: se perdería el porcentaje que eligió cada empresa.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/cola_de_equipos.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('La cola informada por los equipos no se revierte: se perdería lo último que dijo cada caja.');
    }
};

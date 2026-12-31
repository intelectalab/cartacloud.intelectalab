<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/caja_de_ambiente.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('La caja de cada ambiente no se revierte: indica qué mesas cobra cada caja.');
    }
};

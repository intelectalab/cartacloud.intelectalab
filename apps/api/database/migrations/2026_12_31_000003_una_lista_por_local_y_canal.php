<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/listas_de_precio.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Sin esta regla, dos listas podrían dar precios distintos a la misma venta.');
    }
};

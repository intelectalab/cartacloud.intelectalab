<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/costos.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Los datos de costos no se revierten: guardan el IGV de las compras y las causas de merma.');
    }
};

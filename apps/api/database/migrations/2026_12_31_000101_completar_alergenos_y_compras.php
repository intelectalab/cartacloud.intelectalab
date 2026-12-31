<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/alergenos_y_compras.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Los alérgenos no se revierten: se volverían a mostrar los que ya se quitaron.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/puntos_de_atencion.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Los equipos de mozo y cocina no se revierten: se perdería quién usó cada equipo.');
    }
};

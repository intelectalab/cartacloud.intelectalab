<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/carta.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Los cambios de la carta no se revierten: guardan qué se retiró y por qué.');
    }
};

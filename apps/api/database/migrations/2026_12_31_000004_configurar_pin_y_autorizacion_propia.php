<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/pin_y_autorizacion_propia.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Los ajustes de PIN y autorización no se revierten: se perdería lo que configuró cada empresa.');
    }
};

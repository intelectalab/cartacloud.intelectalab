<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/dispositivos_y_sincronizacion.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON codigo_enlace TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Los dispositivos y la sincronización no se revierten: se perdería quién usó cada caja.');
    }
};

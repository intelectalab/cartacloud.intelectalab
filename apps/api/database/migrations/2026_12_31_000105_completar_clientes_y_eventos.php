<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/clientes_y_eventos.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON cotizacion_adelanto TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Los clientes y los eventos no se revierten: se perderían datos de cada empresa.');
    }
};

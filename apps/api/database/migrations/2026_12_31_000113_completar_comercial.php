<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/comercial.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT ON venta_detalle_componente, sugerencia_mostrada TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Los combos, las promociones y los puntos no se revierten: se perderían datos de cada empresa.');
    }
};

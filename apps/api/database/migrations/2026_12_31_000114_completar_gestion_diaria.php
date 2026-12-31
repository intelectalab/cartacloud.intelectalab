<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/gestion_diaria.sql')));
        $dueno->unprepared('GRANT EXECUTE ON FUNCTION crear_particiones(integer) TO cartacloud_app');
        $dueno->select('select crear_particiones(3)');
    }

    public function down(): void
    {
        throw new RuntimeException('Los pagos, las órdenes y las revisiones no se revierten: se perderían datos de cada empresa.');
    }
};

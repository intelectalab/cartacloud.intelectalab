<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->getPdo()->exec(File::get(database_path('esquema/indices_de_reportes.sql')));
    }

    public function down(): void
    {
        DB::connection('dueno')->getPdo()->exec('drop index ix_venta_anulada, ix_item_anulacion_detalle, ix_comanda_venta');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/canales.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON enlace_publico, pedido_en_linea, pedido_en_linea_detalle, zona_reparto, reserva, fila_virtual, pedido_delivery TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Los canales de venta no se revierten: se perderían los pedidos y las reservas de cada empresa.');
    }
};

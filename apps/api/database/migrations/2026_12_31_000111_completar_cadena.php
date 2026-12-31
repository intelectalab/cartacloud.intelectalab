<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/cadena.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON franquicia_invitacion, franquicia_contrato, regalia, carta_maestra, carta_maestra_excepcion, carta_adoptada TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Las funciones de cadena no se revierten: se perderían datos de cada empresa.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/comprobantes_electronicos.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON comprobante_archivo, credencial_sunat TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('Los comprobantes electrónicos no se revierten: se perderían los XML y las constancias.');
    }
};

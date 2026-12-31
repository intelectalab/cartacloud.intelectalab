<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/declaraciones_de_arqueo.sql')));
        $dueno->unprepared(<<<'SQL'
            GRANT SELECT, INSERT ON arqueo_declaracion TO cartacloud_app;
            REVOKE UPDATE ON arqueo_detalle FROM cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Las declaraciones de arqueo no se revierten: guardan lo que contó cada cajero.');
    }
};

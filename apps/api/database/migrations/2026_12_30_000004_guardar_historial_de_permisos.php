<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $dueno = DB::connection('dueno');
        $dueno->getPdo()->exec(File::get(database_path('esquema/roles_y_permisos.sql')));
        $dueno->unprepared('GRANT SELECT, INSERT, UPDATE ON rol_capacidad, usuario_local TO cartacloud_app');
    }

    public function down(): void
    {
        throw new RuntimeException('El historial de permisos no se revierte: guarda quién dio y retiró cada uno.');
    }
};

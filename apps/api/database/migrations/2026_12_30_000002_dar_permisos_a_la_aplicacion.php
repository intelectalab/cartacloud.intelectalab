<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::connection('dueno')->unprepared(<<<'SQL'
            GRANT USAGE ON SCHEMA public TO cartacloud_app;

            DO $$
            DECLARE t record;
            BEGIN
              FOR t IN
                SELECT c.relname
                FROM pg_class c
                JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
                WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r','p') AND NOT c.relispartition
              LOOP
                EXECUTE format('GRANT SELECT, INSERT, UPDATE ON %I TO cartacloud_app', t.relname);
              END LOOP;
            END $$;

            REVOKE UPDATE ON auditoria FROM cartacloud_app;
            GRANT SELECT, UPDATE ON empresa TO cartacloud_app;
            GRANT SELECT ON tasa_impuesto, capacidad, alergeno, feriado TO cartacloud_app;
            GRANT EXECUTE ON FUNCTION tenants_existentes() TO cartacloud_app;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Los permisos iniciales no se revierten.');
    }
};

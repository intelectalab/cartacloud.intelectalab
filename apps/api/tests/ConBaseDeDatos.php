<?php

namespace Tests;

use Illuminate\Database\DatabaseTransactionsManager as AvisosReales;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait ConBaseDeDatos
{
    public static function exigirBaseDePruebas(string $base): void
    {
        if (! str_ends_with($base, '_pruebas')) {
            throw new RuntimeException("Las pruebas borran la base: \"$base\" no termina en _pruebas.");
        }
    }

    protected function setUpConBaseDeDatos(): void
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->recrearEsquema();
            RefreshDatabaseState::$migrated = true;
        }

        $this->usarAvisosDeTransaccion(new DatabaseTransactionsManager([DB::getDefaultConnection()]));
        DB::beginTransaction();
    }

    protected function salirDeLaTransaccionDePrueba(): void
    {
        DB::rollBack();
        $this->usarAvisosDeTransaccion(new AvisosReales);
    }

    protected function tearDownConBaseDeDatos(): void
    {
        DB::rollBack(0);
        DB::disconnect();
        DB::disconnect('dueno');
    }

    private function usarAvisosDeTransaccion(AvisosReales $avisos): void
    {
        $this->app->instance('db.transactions', $avisos);
        DB::connection()->setTransactionManager($avisos);
    }

    private function recrearEsquema(): void
    {
        $dueno = DB::connection('dueno');
        self::exigirBaseDePruebas($dueno->scalar('select current_database()'));

        $dueno->unprepared("set lock_timeout = '10s'; drop schema if exists nucleo cascade; drop schema public cascade; create schema public;");

        if (Artisan::call('migrate', ['--database' => 'dueno', '--force' => true]) !== 0) {
            throw new RuntimeException(Artisan::output());
        }

        $dueno->unprepared(<<<'SQL'
            select setval(format('%I.%I', schemaname, sequencename)::regclass, 100000 * row_number() over (order by schemaname, sequencename))
            from pg_sequences where schemaname in ('public', 'nucleo')
            SQL);
    }
}

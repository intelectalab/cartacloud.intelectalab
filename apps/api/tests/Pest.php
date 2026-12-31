<?php

use Core\Api\OperacionEnLinea;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Aislamiento\Fabrica;
use Tests\Aislamiento\Modelos\LocalDePrueba;
use Tests\Api\ComoEmpresa;
use Tests\ConBaseDeDatos;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Arquitectura', 'Sunat');
pest()->extend(TestCase::class)->use(ConBaseDeDatos::class)->in('Base', 'Aislamiento', 'Api', 'Permisos/Servidor', 'Bitacora', 'Acceso', 'Carta', 'Configuracion', 'Caja/Servidor', 'Personal/Servidor', 'Costeo/Servidor', 'Clientes', 'Eventos', 'Canales/Servidor', 'IA/Servidor', 'Reportes', 'Dispositivos', 'Sincronizacion/Servidor', 'Sitio', 'Interno', 'Pronostico/Servidor', 'Cadena/Servidor', 'Comprobantes', 'Comercial/Servidor', 'Nodo', 'Correo');

function conDosEmpresas(): void
{
    beforeEach(function () {
        Tenancy::olvidar();
        $this->a = Fabrica::empresaCompleta('20111111111');
        $this->b = Fabrica::empresaCompleta('20222222222');
    });
    afterEach(fn () => Tenancy::olvidar());
}

function empresaEnLaBase(): ?string
{
    return DB::scalar("select current_setting('app.tenant_id', true)");
}

function enLaApi(Closure $rutas): void
{
    Route::middleware('api')->prefix('v1')->group($rutas);
}

function pedirComo(EmpresaDePrueba $empresa): string
{
    return ComoEmpresa::class.":$empresa->id";
}

function borrarLoConfirmado(EmpresaDePrueba $empresa): void
{
    DB::connection('dueno')->transaction(function (Connection $dueno) use ($empresa) {
        $dueno->select("select set_config('app.tenant_id', ?, true)", [(string) $empresa->id]);
        $dueno->table('operacion_en_linea')->delete();
        $dueno->table('local')->where('id', '<>', $empresa->localId)->delete();
    });
}

function guardados(EmpresaDePrueba $empresa): array
{
    return Tenancy::ejecutarComo($empresa->id, fn () => [LocalDePrueba::count() - 1, OperacionEnLinea::count()]);
}

function rutaProtegida(Closure $operacion, ?EmpresaDePrueba $empresa = null, string $uri = 'locales'): void
{
    enLaApi(fn () => Route::post($uri, $operacion)->middleware([pedirComo($empresa ?? test()->a), 'evitar-repetidos']));
}

function crearLocal(Request $peticion): LocalDePrueba
{
    return LocalDePrueba::create(['nombre' => $peticion->input('nombre', 'Nuevo'), 'direccion' => 'Av. 1']);
}

function enviar(array $datos = ['nombre' => 'Sur'], string $uri = 'locales', ?string $clave = null): TestResponse
{
    return test()->postJson("v1/$uri", $datos, ['Idempotency-Key' => $clave ?? test()->clave]);
}

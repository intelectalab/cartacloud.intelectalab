<?php

namespace Pos\Api\Interno;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Interno\EmpresasDelEquipo;
use Core\Auth\Interno\RegistroDelEquipo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Pos\Application\IA\GuardarClave;
use Pos\Application\IA\ProbarConexion;
use Pos\Application\Interno\AccionInterna;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\ClaveMalEscrita;
use Pos\Infrastructure\IA\GastoDelMes;
use Pos\Infrastructure\IA\ModeloDeIa;
use Pos\Infrastructure\IA\TopeDePlan;

final readonly class InteligenciaController
{
    private const int MC_POR_CENTIMO = 1000;

    public function __construct(private GuardarClave $claves, private ProbarConexion $conexion) {}

    public function ver(): JsonResponse
    {
        $proveedor = $this->conexion->proveedor();

        return new JsonResponse([
            'clave_guardada_en' => ClaveGuardada::guardadaEn($proveedor),
            'clave_sirve' => ClaveGuardada::vigente($proveedor) !== null,
            'modelo' => ModeloDeIa::vigente($proveedor)->only(['modelo', 'precio_entrada', 'precio_salida', 'soles_por_dolar', 'verificado_en']),
            'topes' => array_map(fn (string $plan): array => ['plan' => $plan, 'tope_mc' => TopeDePlan::vigente($plan)], ['mostrador', 'local', 'cadena']),
            'empresas' => EmpresasDelEquipo::enCada(fn (): array => GastoDelMes::deLaEmpresa()),
        ]);
    }

    public function guardarClave(#[\SensitiveParameter] Request $peticion): Response
    {
        $peticion->validate(['clave' => ['required', 'string', 'max:500']]);
        try {
            $clave = new Clave(trim($peticion->string('clave')->value()));
        } catch (ClaveMalEscrita) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['clave' => 'La clave no parece completa. Cópiala entera desde OpenAI. No se guardó nada.']);
        }
        $motivo = $this->claves->guardar($clave);
        if ($motivo !== null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['clave' => $motivo->alProbarLaClave().' No se guardó nada.']);
        }
        RegistroDelEquipo::anotar(AccionInterna::GuardarClaveDeIa, 'ia_clave:'.$this->conexion->proveedor());

        return response()->noContent();
    }

    public function cambiarTope(Request $peticion): Response
    {
        $peticion->validate([
            'plan' => ['required', 'string', 'in:mostrador,local,cadena'],
            'tope_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000'],
        ]);
        $plan = $peticion->string('plan')->value();
        DB::transaction(function () use ($peticion, $plan): void {
            $antes = TopeDePlan::vigente($plan);
            $nuevo = $peticion->integer('tope_cent') * self::MC_POR_CENTIMO;
            TopeDePlan::cambiar($plan, $nuevo);
            RegistroDelEquipo::anotar(AccionInterna::CambiarTopeDeIa, "ia_tope_plan:$plan", ['antes_mc' => $antes, 'despues_mc' => $nuevo]);
        });

        return response()->noContent();
    }
}

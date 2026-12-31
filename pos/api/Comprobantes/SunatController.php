<?php

namespace Pos\Api\Comprobantes;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Comprobantes\AdministrarCredencial;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Credencial;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Permisos\Persona;

final readonly class SunatController
{
    public function __construct(private AdministrarCredencial $credenciales) {}

    public function ver(): JsonResponse
    {
        $credencial = Credencial::vigente();
        $pendientes = Comprobante::query()->whereIn('estado', [EstadoDelComprobante::Emitido->value, EstadoDelComprobante::Enviado->value]);

        return new JsonResponse([
            'ambiente' => ConexionConSunat::ambiente(),
            'situacion' => self::situacion($credencial),
            'ruc' => Empresa::actual()->ruc,
            'pendientes' => (clone $pendientes)->count(),
            'detenidos' => (clone $pendientes)->whereNotNull('envio_detenido')->count(),
            'atrasados' => (clone $pendientes)->where('emitido_en', '<', Carbon::now('UTC')->subHours(config()->integer('sunat.horas_de_alerta'))->toIso8601String())->count(),
            'credencial' => $credencial === null ? null : [
                'titular' => $credencial->titular, 'usuario_sol' => $credencial->usuario_sol,
                'vigente_desde' => EnUtc::de($credencial->vigente_desde), 'vigente_hasta' => EnUtc::de($credencial->vigente_hasta),
                'clave_comprobada_en' => EnUtc::de($credencial->clave_comprobada_en), 'clave_rechazada_en' => EnUtc::de($credencial->clave_rechazada_en),
                'guardada_en' => EnUtc::de($credencial->guardada_en), 'guardada_por' => Persona::query()->whereKey($credencial->guardada_por)->value('nombre'),
            ],
        ]);
    }

    public function guardar(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'certificado' => ['required', 'string', 'max:100000'],
            'contrasena' => ['required', 'string', 'max:200'],
            'usuario_sol' => ['required', 'string', 'max:20', 'regex:/\A[A-Za-z0-9]+\z/'],
            'clave_sol' => ['required', 'string', 'max:100'],
        ]);
        $this->credenciales->guardar($datos['certificado'], $datos['contrasena'], strtoupper($datos['usuario_sol']), $datos['clave_sol']);

        return $this->ver();
    }

    public function retirar(Request $peticion): JsonResponse
    {
        $this->credenciales->retirar(Motivo::de($peticion));

        return $this->ver();
    }

    private static function situacion(?Credencial $credencial): string
    {
        $ahora = Carbon::now('UTC');

        return match (true) {
            $credencial === null => 'sin_datos',
            $ahora->greaterThan($credencial->vigente_hasta) => 'certificado_vencido',
            $credencial->clave_rechazada_en !== null => 'clave_rechazada',
            ConexionConSunat::ambiente() === null => 'apagado',
            $ahora->addDays(config()->integer('sunat.dias_de_aviso_de_vencimiento'))->greaterThan($credencial->vigente_hasta) => 'por_vencer',
            default => 'encendido',
        };
    }
}

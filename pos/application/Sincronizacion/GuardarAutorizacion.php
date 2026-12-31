<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;
use Pos\Application\Autorizaciones\AccionDeAutorizacion;
use Pos\Domain\Autorizaciones\ViaDeAutorizacion;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Autorizaciones\Autorizacion;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class GuardarAutorizacion implements Manejador
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'autorizacion_id' => ['required', 'uuid'],
            'capacidad' => ['required', Rule::enum(Capacidad::class)],
            'solicitado_por' => ['required', 'integer:strict', 'min:1'],
            'autorizado_por' => ['required', 'integer:strict', 'min:1'],
            'objeto_tipo' => ['required', 'string', 'max:60'],
            'objeto_id' => ['required', 'string', 'max:60'],
            'detalle' => ['nullable', 'array'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $localId = $operacion->dispositivo->local_id;
        $quienes = ['solicitado_por' => $datos['solicitado_por'], 'autorizado_por' => $datos['autorizado_por']];
        $objeto = ['capacidad' => $datos['capacidad'], 'objeto_tipo' => $datos['objeto_tipo'], 'objeto_id' => $datos['objeto_id']];
        $respuesta = ['autorizacion_id' => $datos['autorizacion_id']];
        if (Autorizacion::query()->whereKey($datos['autorizacion_id'])->exists()) {
            return Autorizacion::query()->where(['id' => $datos['autorizacion_id'], 'local_id' => $localId, ...$quienes, ...$objeto])->exists()
                ? $respuesta : throw new OperacionRechazada(MotivoDeRechazo::YaRegistrado);
        }
        Autorizacion::query()->create([
            'id' => $datos['autorizacion_id'], 'local_id' => $localId, ...$quienes, ...$objeto, 'via' => ViaDeAutorizacion::PinEnDispositivo,
            'dispositivo_id' => $operacion->dispositivo->id, 'ocurrido_en' => $datos['ocurrido_en'],
            'detalle' => isset($datos['detalle']) ? json_encode($datos['detalle'], JSON_THROW_ON_ERROR) : null,
        ]);
        $capacidad = Capacidad::from($datos['capacidad']);
        $permisos = $this->asignaciones->permisosDe($datos['autorizado_por']);
        if (! $permisos->tiene($capacidad, $localId)
            || ($datos['solicitado_por'] === $datos['autorizado_por'] && ! $permisos->puedeAutorizarse($capacidad, $localId))) {
            BandejaDeRevision::anotar(TipoDeRevision::SinPermiso, $localId, 'autorizacion', $datos['autorizacion_id'], [...$quienes, ...$objeto]);
        }
        Bitacora::registrar(AccionDeAutorizacion::Registrar, 'autorizacion', $datos['autorizacion_id'], [
            ...$quienes, ...$objeto, 'via' => ViaDeAutorizacion::PinEnDispositivo->value, 'ocurrido_en' => $datos['ocurrido_en'],
        ], $localId);

        return $respuesta;
    }
}

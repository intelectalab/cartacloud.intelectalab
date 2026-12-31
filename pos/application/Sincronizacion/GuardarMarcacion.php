<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;
use Pos\Domain\Personal\TipoDeMarcacion;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Personal\MarcacionGuardada;
use Pos\Infrastructure\Personal\PersonalDelLocal;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class GuardarMarcacion implements Manejador
{
    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'marcacion_id' => ['required', 'uuid'],
            'tipo' => ['required', Rule::enum(TipoDeMarcacion::class)],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $localId = $operacion->dispositivo->local_id;
        if (! PersonalDelLocal::trabajoAlgunaVez($operacion->personaId(), $localId)) {
            throw new OperacionRechazada(MotivoDeRechazo::PersonaNoValida);
        }
        MarcacionGuardada::query()->create([
            'id' => $datos['marcacion_id'], 'local_id' => $localId, 'usuario_id' => $operacion->personaId(), 'tipo' => $datos['tipo'],
            'ocurrido_en' => $datos['ocurrido_en'], 'dispositivo_id' => $operacion->dispositivo->id,
        ]);
        $limiteMs = config()->integer('dispositivos.desfase_maximo_ms');
        $adelantoMs = CarbonImmutable::now()->diffInMilliseconds(CarbonImmutable::parse($datos['ocurrido_en']));
        if ($adelantoMs > $limiteMs || abs($operacion->desfaseMs) > $limiteMs) {
            BandejaDeRevision::anotar(TipoDeRevision::RelojDesfasado, $localId, 'marcacion', $datos['marcacion_id'], [
                'desfase_ms' => $operacion->desfaseMs, 'usuario_id' => $operacion->personaId(),
            ]);
        }
        Bitacora::registrar(AccionDeSincronizacion::Marcar, 'marcacion', $datos['marcacion_id'], ['tipo' => $datos['tipo'], 'ocurrido_en' => $datos['ocurrido_en']], $localId);

        return ['marcacion_id' => $datos['marcacion_id']];
    }
}

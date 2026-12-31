<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Core\Audit\Bitacora;
use Pos\Application\Carta\AccionDeCarta;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Costeo\Plato;

final readonly class GuardarAgotado implements Manejador
{
    public function __construct(private TurnosDelEquipo $turnos) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'producto_id' => ['required', 'integer:strict', 'min:1'],
            'agotado' => ['required', 'boolean'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $localId = $operacion->dispositivo->local_id;
        $productoId = $datos['producto_id'];
        if (Plato::query()->whereKey($productoId)->lockForUpdate()->doesntExist()) {
            throw OperacionRechazada::porDatos(['producto_id' => 'El plato no existe en tu empresa.']);
        }
        $momento = min($operacion->enHoraDelServidor(CarbonImmutable::parse($datos['ocurrido_en'])), CarbonImmutable::now());
        $aplicado = ! self::hayUnCambioPosterior($localId, $productoId, $momento)
            && self::aplicar($operacion, $localId, $productoId, (bool) $datos['agotado'], $momento);
        $this->turnos->revisarPermiso($operacion, Capacidad::AgotadoMarcar, 'producto', (string) $productoId);

        return ['aplicado' => $aplicado];
    }

    private static function hayUnCambioPosterior(int $localId, int $productoId, CarbonImmutable $momento): bool
    {
        $instante = $momento->format('Y-m-d H:i:s.uP');

        return Agotado::query()->where('local_id', $localId)->where('producto_id', $productoId)
            ->where(fn ($cambio) => $cambio->where('desde', '>', $instante)->orWhere('hasta', '>', $instante))->exists();
    }

    private static function aplicar(OperacionDelEquipo $operacion, int $localId, int $productoId, bool $agotado, CarbonImmutable $momento): bool
    {
        $vigente = Agotado::query()->where('local_id', $localId)->where('producto_id', $productoId)->whereNull('hasta')->first();
        if (($vigente !== null) === $agotado) {
            return false;
        }
        $instante = $momento->format('Y-m-d H:i:s.uP');
        if ($vigente === null) {
            $vigente = Agotado::query()->create(['local_id' => $localId, 'producto_id' => $productoId, 'desde' => $instante, 'marcado_por' => $operacion->personaId()]);
        } else {
            Agotado::query()->whereKey($vigente->id)->update(['hasta' => $instante]);
        }
        Bitacora::registrar($agotado ? AccionDeCarta::MarcarAgotado : AccionDeCarta::RetirarAgotado, 'agotado', $vigente->id, ['producto_id' => $productoId], $localId);

        return true;
    }
}

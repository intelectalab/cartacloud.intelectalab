<?php

namespace Pos\Application\Nodo;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pos\Application\Sincronizacion\OperacionDelEquipo;
use Pos\Domain\Sincronizacion\EstadoDeComanda;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Nodo\ComandasDelNodo;
use Pos\Infrastructure\Nodo\Nodo;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\Revision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class RecibirComandas
{
    public function __construct(private Factory $validador) {}

    /**
     * @param  list<mixed>  $comandas
     * @param  list<array{trabajo_id: string, comanda_id: string, intento: int, impresora_id?: int|null, resultado: string, error?: string|null, ocurrido_en: string}>  $impresiones
     * @return array{recibidas: int, rechazadas: list<array{comanda_id: string|null, motivo: string}>}
     */
    public function guardar(Nodo $nodo, array $comandas, array $impresiones): array
    {
        return DB::transaction(function () use ($nodo, $comandas, $impresiones): array {
            $rechazadas = [];
            foreach ($comandas as $comanda) {
                $datos = is_array($comanda) ? $comanda : [];
                $motivo = $this->motivoParaRechazar($nodo->local_id, $datos);
                if ($motivo !== null) {
                    $id = is_string($datos['comanda_id'] ?? null) ? $datos['comanda_id'] : null;
                    self::dejarPorRevisar($nodo, $id, $motivo, $comanda);
                    $rechazadas[] = ['comanda_id' => $id, 'motivo' => $motivo->value];
                }
            }
            ComandasDelNodo::anotarImpresiones($nodo->local_id, $impresiones);

            return ['recibidas' => count($comandas) - count($rechazadas), 'rechazadas' => $rechazadas];
        });
    }

    /** @param  array<mixed>  $comanda */
    private function motivoParaRechazar(int $localId, array $comanda): ?MotivoDeRechazo
    {
        $revision = $this->validador->make($comanda, self::reglas());
        if ($revision->fails()) {
            return MotivoDeRechazo::DatosInvalidos;
        }
        $datos = $revision->validated();
        if (Area::query()->whereKey($datos['area_preparacion_id'])->where('local_id', $localId)->doesntExist()) {
            return MotivoDeRechazo::DatosInvalidos;
        }
        if (isset($datos['mozo_id']) && Persona::query()->whereKey($datos['mozo_id'])->doesntExist()) {
            $datos['mozo_id'] = null;
        }
        try {
            return DB::transaction(fn (): bool => ComandasDelNodo::guardar($localId, $datos)) ? null : MotivoDeRechazo::YaRegistrado;
        } catch (UniqueConstraintViolationException) {
            return MotivoDeRechazo::YaRegistrado;
        }
    }

    /** @return array<string, mixed> */
    private static function reglas(): array
    {
        return [
            'comanda_id' => ['required', 'uuid'],
            'venta_id' => ['required', 'uuid'],
            'area_preparacion_id' => ['required', 'integer:strict', 'min:1'],
            'tanda' => ['required', 'integer:strict', 'min:1'],
            'es_anadido' => ['nullable', 'boolean'],
            'es_anulacion' => ['nullable', 'boolean'],
            'mesa_texto' => ['nullable', 'string', 'max:80'],
            'mozo_id' => ['nullable', 'integer:strict', 'min:1'],
            'enviada_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'estado' => ['required', Rule::enum(EstadoDeComanda::class)],
            'listo_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'entregado_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'items' => ['required', 'list', 'min:1', 'max:2000'],
            'items.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'items.*.linea_id' => ['required', 'uuid'],
            'items.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'items.*.texto' => ['required', 'string', 'max:300'],
            'items.*.modificadores' => ['nullable', 'list', 'max:400'],
            'items.*.modificadores.*' => ['string', 'max:200'],
            'recibida_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'en_preparacion_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ];
    }

    private static function dejarPorRevisar(Nodo $nodo, ?string $comandaId, MotivoDeRechazo $motivo, mixed $original): void
    {
        $referencia = $comandaId === null || mb_strlen($comandaId) > 80 ? hash('sha256', json_encode($original, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) : $comandaId;
        $yaEsta = Revision::query()->where('tipo', TipoDeRevision::Rechazo->value)->where('referencia_id', $referencia)->where('detalle->motivo', $motivo->value)->exists();
        if (! $yaEsta) {
            BandejaDeRevision::anotar(TipoDeRevision::Rechazo, $nodo->local_id, 'comanda', $referencia, [
                'motivo' => $motivo->value, 'nodo_id' => $nodo->id, 'operacion' => ['tipo' => 'comanda.enviar', 'datos' => $original],
            ]);
        }
    }
}

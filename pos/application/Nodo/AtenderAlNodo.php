<?php

namespace Pos\Application\Nodo;

use Illuminate\Support\Carbon;
use Pos\Infrastructure\Nodo\ConfiguracionDelNodo;
use Pos\Infrastructure\Nodo\Nodo;
use Pos\Infrastructure\Nodo\OrdenDelNodo;

final readonly class AtenderAlNodo
{
    public function __construct(private ConfiguracionDelNodo $configuracion) {}

    /**
     * @param  array{version: string, ip_local?: string|null, marca?: string|null, impresoras: list<array{id: int, estado: string}>, impresoras_del_sistema: list<string>, resultados: list<array{orden_id: string, estado: string, detalle?: string|null}>}  $datos
     * @return array<string, mixed>
     */
    public function contacto(Nodo $nodo, array $datos): array
    {
        $ahora = Carbon::now('UTC')->format('Y-m-d H:i:s.uP');
        $nodo->update([
            'version' => $datos['version'], 'ip_local' => $datos['ip_local'] ?? null, 'ultimo_contacto' => $ahora,
            'impresoras' => $datos['impresoras'], 'impresoras_del_sistema' => $datos['impresoras_del_sistema'],
        ]);
        foreach ($datos['resultados'] as $resultado) {
            OrdenDelNodo::query()->whereKey($resultado['orden_id'])->where('nodo_id', $nodo->id)->whereNull('estado')->update([
                'estado' => $resultado['estado'], 'detalle' => $resultado['detalle'] ?? null, 'resuelta_en' => $ahora,
            ]);
        }
        $configuracion = $this->configuracion->para($nodo->local_id);
        $marca = hash('sha256', json_encode($configuracion, JSON_THROW_ON_ERROR));

        return [
            'marca' => $marca,
            ...($marca === ($datos['marca'] ?? null) ? [] : ['configuracion' => $configuracion]),
            'ordenes' => self::ordenesDe($nodo),
        ];
    }

    /** @return list<array{orden_id: string, tipo: string, impresora_id: int}> */
    private static function ordenesDe(Nodo $nodo): array
    {
        $desde = Carbon::now('UTC')->subSeconds(config()->integer('nodo.segundos_para_probar'))->format('Y-m-d H:i:s.uP');

        return array_values(OrdenDelNodo::query()->where('nodo_id', $nodo->id)->whereNull('estado')->where('pedida_en', '>=', $desde)->orderBy('pedida_en')->get()
            ->map(fn (OrdenDelNodo $orden): array => ['orden_id' => $orden->id, 'tipo' => $orden->tipo, 'impresora_id' => $orden->impresora_id])->all());
    }
}

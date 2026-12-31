<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Api\Periodo;
use Pos\Api\Rangos;
use Pos\Application\Cadena\AdministrarRed;
use Pos\Application\Cadena\PrepararRegalias;
use Pos\Domain\Cadena\CalculoDeRegalia;
use Pos\Domain\Cadena\MesDeRegalia;
use Pos\Infrastructure\Cadena\Invitacion;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;
use Pos\Infrastructure\Cadena\Red;
use Pos\Infrastructure\Cadena\RegaliaPreparada;
use Pos\Infrastructure\Costeo\Calendario;

final class FranquiciasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['activas' => ['nullable', 'in:true,false'], 'comparte' => ['nullable', 'in:true,false']]);
        Filtros::revisar($peticion);
        $consulta = Red::query()->when($peticion->filled('activas'), fn (Builder $una) => $peticion->boolean('activas')
            ? $una->whereNull('terminada_en') : $una->whereNotNull('terminada_en'))
            ->when($peticion->filled('comparte'), fn (Builder $una) => $una->where('comparte_reportes', $peticion->boolean('comparte')));
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', 'desde');
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'ruc', 'razon_social']);

        return Pagina::de($peticion, $consulta, new Orden('franquicias', ['nombre' => 'asc'], 'id'), self::presentar(...));
    }

    public function ver(int $franquicia): JsonResponse
    {
        return new JsonResponse(self::presentar(Red::query()->findOrFail($franquicia)));
    }

    public function editar(Request $peticion, int $franquicia): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'regalia_bp' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:10000'],
            'marketing_bp' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:10000'],
        ]);

        return new JsonResponse(self::presentar(AdministrarRed::editar($franquicia, $datos)));
    }

    public function terminar(Request $peticion, int $franquicia): Response
    {
        AdministrarRed::terminar($franquicia, Motivo::de($peticion));

        return response()->noContent();
    }

    public function invitaciones(Request $peticion): JsonResponse
    {
        $pendientes = Invitacion::query()->whereNull('aceptada_en')->whereNull('anulada_en')->whereRaw('vence_en > now()');
        Filtros::porDia($peticion, $pendientes, 'creada_en');
        Filtros::porTexto($peticion, $pendientes, ['nombre', 'ruc']);

        return Pagina::de($peticion, $pendientes, new Orden('invitaciones', ['creada_en' => 'desc'], 'id'), fn (Invitacion $una): array => [
            ...$una->only(['id', 'nombre', 'ruc', 'regalia_bp', 'marketing_bp', 'desde']), 'vence_en' => EnUtc::de($una->vence_en),
        ]);
    }

    public function invitar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'ruc' => ['required', 'digits:11'],
            'regalia_bp' => ['required', 'integer:strict', 'min:0', 'max:10000'],
            'marketing_bp' => ['required', 'integer:strict', 'min:0', 'max:10000'],
            'desde' => ['required', 'date_format:Y-m-d'],
        ]);

        return new JsonResponse(AdministrarRed::invitar([
            'nombre' => $peticion->string('nombre')->trim()->value(),
            'ruc' => $peticion->string('ruc')->value(),
            'regalia_bp' => $peticion->integer('regalia_bp'),
            'marketing_bp' => $peticion->integer('marketing_bp'),
            'desde' => $peticion->string('desde')->value(),
        ]), 201);
    }

    public function anularInvitacion(int $invitacion): Response
    {
        AdministrarRed::anularInvitacion($invitacion);

        return response()->noContent();
    }

    public function calcular(Request $peticion, int $franquicia): JsonResponse
    {
        $peticion->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $red = Red::query()->findOrFail($franquicia);
        $hoy = Calendario::hoy();
        $mes = PrepararRegalias::mes($red, $peticion->string('mes')->value() ?: MesDeRegalia::anteriorA($hoy));

        return new JsonResponse([
            'desde' => $mes->desde,
            'hasta' => $mes->hasta,
            'mes_terminado' => $mes->termino($hoy),
            ...self::importes(PrepararRegalias::calcular($red, $mes)),
        ]);
    }

    public function preparar(Request $peticion, int $franquicia): JsonResponse
    {
        $peticion->validate(['mes' => ['required', 'date_format:Y-m'], 'venta_neta_cent' => ['required', 'integer:strict']]);

        return new JsonResponse(['id' => PrepararRegalias::preparar($franquicia, $peticion->string('mes')->value(), $peticion->integer('venta_neta_cent'))->id], 201);
    }

    public function regalias(Request $peticion): JsonResponse
    {
        $peticion->validate(['franquicia_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'], 'estado' => ['nullable', 'in:por_facturar,facturada,anulada']]);
        Filtros::revisar($peticion);
        $consulta = Nombres::agregar(RegaliaPreparada::query(), 'red_id', Red::query())
            ->when($peticion->filled('franquicia_id'), fn (Builder $una) => $una->where('red_id', $peticion->integer('franquicia_id')))
            ->when($peticion->filled('desde'), fn (Builder $una) => $una->where('hasta', '>=', $peticion->string('desde')->value()))
            ->when($peticion->filled('hasta'), fn (Builder $una) => $una->where('desde', '<=', $peticion->string('hasta')->value()));
        match ($peticion->string('estado')->value()) {
            'por_facturar' => $consulta->whereNull('anulada_en')->whereNull('comprobante_id'),
            'facturada' => $consulta->whereNull('anulada_en')->whereNotNull('comprobante_id'),
            'anulada' => $consulta->whereNotNull('anulada_en'),
            default => $consulta,
        };
        Filtros::porTexto($peticion, $consulta, ['ruc', 'razon_social'], ['red_id' => Red::query()]);

        return Pagina::de($peticion, $consulta, new Orden('regalias', ['desde' => 'desc'], 'id'), self::presentarRegalia(...));
    }

    public function verRegalia(int $regalia): JsonResponse
    {
        $una = Nombres::agregar(RegaliaPreparada::query(), 'red_id', Red::query())->findOrFail($regalia);

        return new JsonResponse([
            ...self::presentarRegalia($una),
            'factura' => [
                ...$una->only(['ruc', 'razon_social']),
                'emitida' => $una->comprobante_id !== null,
                'conceptos' => array_values(array_filter([
                    ['descripcion' => 'Regalía por uso de marca', 'porcentaje_bp' => $una->regalia_bp, 'valor_cent' => $una->regalia_cent],
                    ['descripcion' => 'Aporte de marketing', 'porcentaje_bp' => $una->marketing_bp, 'valor_cent' => $una->marketing_cent],
                ], fn (array $concepto): bool => $concepto['valor_cent'] > 0)),
            ],
        ]);
    }

    public function anularRegalia(Request $peticion, int $regalia): Response
    {
        PrepararRegalias::anular($regalia, Motivo::de($peticion));

        return response()->noContent();
    }

    public function comparar(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $mesPasado = MesDeRegalia::anteriorA(Calendario::hoy());
        $preparadas = RegaliaPreparada::query()->whereNull('anulada_en')->where('hasta', '>=', "$mesPasado-01")->pluck('red_id')->all();
        $datos = [];
        foreach (Red::query()->whereNull('terminada_en')->where('desde', '<=', $periodo->hasta)->orderBy('nombre')->orderBy('id')->get() as $red) {
            $ventas = PuertaDeLaRed::ventasDe($red, max($periodo->desde, $red->desde), $periodo->hasta);
            $datos[] = [
                'franquicia_id' => $red->id,
                'nombre' => $red->nombre,
                'comparte_reportes' => $ventas !== null,
                'mes_por_preparar' => $ventas !== null && MesDeRegalia::de($mesPasado, $red->desde) !== null && ! in_array($red->id, $preparadas, true) ? $mesPasado : null,
                'cuentas' => $ventas?->cuentas,
                'ticket_cent' => $ventas?->ticketCent,
                ...($ventas === null
                    ? ['venta_neta_cent' => null, 'regalia_cent' => null, 'marketing_cent' => null, 'total_cent' => null]
                    : self::importes(new CalculoDeRegalia($ventas->ventaNetaCent, $red->regalia_bp, $red->marketing_bp))),
            ];
        }

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'datos' => $datos]);
    }

    /** @return array<string, int> */
    private static function importes(CalculoDeRegalia $calculo): array
    {
        return [
            'venta_neta_cent' => $calculo->ventaNetaCent,
            'regalia_bp' => $calculo->regaliaBp,
            'marketing_bp' => $calculo->marketingBp,
            'regalia_cent' => $calculo->regaliaCent,
            'marketing_cent' => $calculo->marketingCent,
            'total_cent' => $calculo->totalCent,
        ];
    }

    /** @return array<string, mixed> */
    private static function presentar(Red $red): array
    {
        return [
            ...$red->only(['id', 'nombre', 'ruc', 'razon_social', 'regalia_bp', 'marketing_bp', 'comparte_reportes', 'desde', 'terminada_motivo']),
            'terminada_en' => EnUtc::de($red->terminada_en),
        ];
    }

    /** @return array<string, mixed> */
    private static function presentarRegalia(RegaliaPreparada $una): array
    {
        return [
            ...$una->only(['id', 'desde', 'hasta', 'venta_neta_cent', 'regalia_bp', 'marketing_bp', 'regalia_cent', 'marketing_cent', 'anulada_motivo']),
            'franquicia_id' => $una->red_id,
            'franquicia' => $una->getAttribute('nombre_de_red_id'),
            'total_cent' => $una->regalia_cent + $una->marketing_cent,
            'facturada' => $una->comprobante_id !== null,
            'preparada_en' => EnUtc::de($una->preparada_en),
            'anulada_en' => EnUtc::de($una->anulada_en),
        ];
    }
}

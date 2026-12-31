<?php

namespace Pos\Api\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Canales\Fechas;
use Pos\Api\Motivo;
use Pos\Api\Rangos;
use Pos\Application\Carta\Maestros;
use Pos\Application\Comercial\AdministrarCupones;
use Pos\Infrastructure\Comercial\Cupon;
use Pos\Infrastructure\Comercial\Promocion;

final class CuponesController
{
    private const array CONDICION_POR_ESTADO = [
        'disponible' => 'activo and (usos_maximos is null or usos < usos_maximos)',
        'agotado' => 'activo and usos >= usos_maximos',
        'archivado' => 'not activo',
    ];

    public function listar(Request $peticion, int $promocion): JsonResponse
    {
        Promocion::query()->findOrFail($promocion);
        Fechas::revisar($peticion);
        $estados = Filtros::opciones($peticion, 'estado', array_keys(self::CONDICION_POR_ESTADO));
        $consulta = Cupon::query()->where('promocion_id', $promocion)
            ->when($estados !== [], fn (Builder $cupones) => $cupones->where(function (Builder $grupo) use ($estados): void {
                foreach ($estados as $estado) {
                    $grupo->orWhereRaw('('.self::CONDICION_POR_ESTADO[$estado].')');
                }
            }));
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', "(creado_en at time zone 'America/Lima')::date");
        Busqueda::aplicar($peticion, $consulta, ['codigo']);

        return Pagina::de($peticion, $consulta, new Orden('cupones', ['id' => 'desc']), fn (Cupon $cupon): array => $cupon->only(['id', 'codigo', 'usos_maximos', 'usos', 'activo']));
    }

    public function crear(Request $peticion, int $promocion): JsonResponse
    {
        $peticion->validate([
            'codigo' => ['nullable', 'string', 'max:30', 'regex:/\A\s*[A-Za-z0-9-]{3,20}\s*\z/'],
            'cantidad' => ['nullable', 'integer:strict', 'min:1', 'max:200'],
            'usos_maximos' => ['nullable', 'integer:strict', 'min:1', 'max:1000000'],
        ]);
        if ($peticion->filled('codigo') === $peticion->filled('cantidad')) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['codigo' => 'Escribe un código o indica cuántos quieres crear.']);
        }

        return new JsonResponse(['codigos' => AdministrarCupones::crear(
            $promocion,
            $peticion->filled('codigo') ? $peticion->string('codigo')->value() : null,
            $peticion->integer('cantidad', 1),
            $peticion->filled('usos_maximos') ? $peticion->integer('usos_maximos') : null,
        )], 201);
    }

    public function archivar(Request $peticion, int $cupon): Response
    {
        Maestros::archivar(Cupon::class, $cupon, Motivo::de($peticion), 'activo');

        return response()->noContent();
    }

    public function reactivar(int $cupon): Response
    {
        Maestros::reactivar(Cupon::class, $cupon, 'activo');

        return response()->noContent();
    }

    public function comprobar(Request $peticion): JsonResponse
    {
        $peticion->validate(['codigo' => ['required', 'string', 'max:40'], 'cliente_id' => ['nullable', 'integer:strict', 'min:1']]);

        return new JsonResponse(AdministrarCupones::comprobar(
            $peticion->string('codigo')->value(), $peticion->filled('cliente_id') ? $peticion->integer('cliente_id') : null, $peticion->integer('local_id'),
        ));
    }
}

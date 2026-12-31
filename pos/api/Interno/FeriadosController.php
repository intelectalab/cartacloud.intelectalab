<?php

namespace Pos\Api\Interno;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Interno\RegistroDelEquipo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Pos\Application\Interno\AccionInterna;

final class FeriadosController
{
    public function listar(): JsonResponse
    {
        return new JsonResponse(['datos' => DB::table('feriado')->whereNull('retirado_en')->orderBy('fecha')->get(['fecha', 'nombre'])->all()]);
    }

    public function agregar(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'nombre' => ['required', 'string', 'max:120']]);
        DB::transaction(function () use ($datos): void {
            $guardado = DB::table('feriado')->where('fecha', $datos['fecha'])->lockForUpdate()->first();
            if ($guardado !== null && $guardado->retirado_en === null) {
                throw Problema::de(CodigoDeError::YaExiste, ['fecha' => 'Ese día ya es feriado.']);
            }
            DB::table('feriado')->upsert([[...$datos, 'retirado_en' => null, 'retirado_motivo' => null]], ['fecha'], ['nombre', 'retirado_en', 'retirado_motivo']);
            RegistroDelEquipo::anotar(AccionInterna::AgregarFeriado, "feriado:{$datos['fecha']}", $datos);
        });

        return new JsonResponse($datos, 201);
    }

    public function editar(Request $peticion, string $fecha): JsonResponse
    {
        $datos = $peticion->validate(['nombre' => ['required', 'string', 'max:120']]);
        DB::transaction(function () use ($fecha, $datos): void {
            $antes = self::vigente($fecha);
            DB::table('feriado')->where('fecha', $fecha)->update($datos);
            RegistroDelEquipo::anotar(AccionInterna::EditarFeriado, "feriado:$fecha", ['antes' => $antes, 'despues' => $datos['nombre']]);
        });

        return new JsonResponse(['fecha' => $fecha, ...$datos]);
    }

    public function retirar(Request $peticion, string $fecha): Response
    {
        $peticion->validate(['motivo' => ['required', 'string', 'max:200']]);
        $motivo = $peticion->string('motivo')->value();
        DB::transaction(function () use ($fecha, $motivo): void {
            self::vigente($fecha);
            DB::table('feriado')->where('fecha', $fecha)->update(['retirado_en' => DB::raw('now()'), 'retirado_motivo' => $motivo]);
            RegistroDelEquipo::anotar(AccionInterna::RetirarFeriado, "feriado:$fecha", ['motivo' => $motivo]);
        });

        return response()->noContent();
    }

    private static function vigente(string $fecha): string
    {
        $nombre = DB::table('feriado')->whereRaw('fecha::text = ?', [$fecha])->whereNull('retirado_en')->lockForUpdate()->value('nombre');
        abort_unless(is_string($nombre), 404);

        return $nombre;
    }
}

<?php

namespace Pos\Api\Cadena;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Cadena\AdministrarRed;
use Pos\Application\Cadena\AdoptarCarta;
use Pos\Infrastructure\Cadena\Contrato;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;

final class MiMarcaController
{
    public function ver(): JsonResponse
    {
        $contrato = Contrato::query()->whereNull('terminado_en')->first();
        $terminos = $contrato === null ? null : PuertaDeLaRed::terminosDe($contrato);

        return new JsonResponse(['marca' => $contrato === null ? null : [
            'nombre' => $contrato->matriz_nombre,
            'comparte_reportes' => $contrato->comparte_reportes,
            'unida_en' => EnUtc::de($contrato->aceptado_en),
            'desde' => $terminos?->desde,
            'regalia_bp' => $terminos?->regalia_bp,
            'marketing_bp' => $terminos?->marketing_bp,
            'carta_numero' => $contrato->carta_numero,
            'carta_adoptada_en' => EnUtc::de($contrato->carta_adoptada_en),
        ]]);
    }

    public function leerInvitacion(Request $peticion): JsonResponse
    {
        self::contarIntento();
        $peticion->validate(['codigo' => ['required', 'string', 'max:40']]);
        $invitacion = AdministrarRed::leer($peticion->string('codigo')->value());

        return new JsonResponse([
            'marca' => $invitacion->marca,
            'regalia_bp' => $invitacion->regaliaBp,
            'marketing_bp' => $invitacion->marketingBp,
            'desde' => $invitacion->desde,
            'vence_en' => EnUtc::de($invitacion->venceEn),
        ]);
    }

    public function unirse(Request $peticion): Response
    {
        self::contarIntento();
        $peticion->validate(['codigo' => ['required', 'string', 'max:40'], 'comparte_reportes' => ['required', 'boolean:strict']]);
        AdministrarRed::unirse($peticion->string('codigo')->value(), $peticion->boolean('comparte_reportes'));

        return response()->noContent();
    }

    public function compartir(Request $peticion): Response
    {
        $peticion->validate(['comparte_reportes' => ['required', 'boolean:strict']]);
        AdministrarRed::compartir($peticion->boolean('comparte_reportes'));

        return response()->noContent();
    }

    public function dejar(Request $peticion): Response
    {
        AdministrarRed::dejarLaMarca(Motivo::de($peticion));

        return response()->noContent();
    }

    public function carta(): JsonResponse
    {
        $revision = Contrato::query()->whereNull('terminado_en')->exists() ? AdoptarCarta::revisar() : null;

        return new JsonResponse(['carta' => $revision === null ? null : [...$revision, 'publicada_en' => EnUtc::de($revision['publicada_en'])]]);
    }

    public function adoptar(Request $peticion): JsonResponse
    {
        $peticion->validate(['numero' => ['required', 'integer:strict', 'min:1']]);

        return new JsonResponse(['cambios' => AdoptarCarta::adoptar($peticion->integer('numero'))]);
    }

    private static function contarIntento(): void
    {
        $clave = 'codigo-de-franquicia:'.PersonaActual::exigir();
        if (RateLimiter::tooManyAttempts($clave, config()->integer('cadena.intentos_con_codigo'))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
        }
        RateLimiter::hit($clave, config()->integer('acceso.minutos_de_bloqueo') * 60);
    }
}

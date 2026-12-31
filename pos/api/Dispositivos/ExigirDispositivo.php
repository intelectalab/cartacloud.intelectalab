<?php

namespace Pos\Api\Dispositivos;

use Closure;
use Core\Auth\PersonaActual;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use LogicException;
use Pos\Application\Dispositivos\ErrorDeDispositivos;
use Pos\Application\Dispositivos\TokenDeDispositivo;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExigirDispositivo implements AuthenticatesRequests
{
    public const string CON_PERSONA = self::class.':con_persona';

    public const string AUNQUE_ESTE_REVOCADO = self::class.':aunque_este_revocado';

    private const string ATRIBUTO = 'dispositivo';

    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $modo = ''): Response
    {
        $dispositivo = TokenDeDispositivo::duenoDe((string) $peticion->bearerToken()) ?? throw new AuthenticationException;
        if ($dispositivo->revocado_en !== null && $modo !== 'aunque_este_revocado') {
            throw ErrorDeDispositivos::DispositivoRevocado->problema();
        }
        $peticion->attributes->set(self::ATRIBUTO, $dispositivo);
        $peticion->attributes->set('dispositivo_id', $dispositivo->id);
        if ($modo === 'con_persona') {
            PersonaActual::fijar($this->persona($peticion, $dispositivo));
            self::exigirSuCaja($peticion, $dispositivo);
        }

        return $siguiente($peticion);
    }

    public static function de(Request $peticion): Dispositivo
    {
        $dispositivo = $peticion->attributes->get(self::ATRIBUTO);

        return $dispositivo instanceof Dispositivo ? $dispositivo : throw new LogicException('La ruta no exige un dispositivo.');
    }

    private function persona(Request $peticion, Dispositivo $dispositivo): int
    {
        $id = filter_var($peticion->header('X-Usuario-Id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $this->asignaciones->permisosDe($id)->capacidadesEn($dispositivo->local_id) === []) {
            throw ErrorDeDispositivos::PersonaNoValida->problema();
        }

        return $id;
    }

    private static function exigirSuCaja(Request $peticion, Dispositivo $dispositivo): void
    {
        $turno = $peticion->route('turno');
        $caja = $peticion->route('caja');
        $esSuya = ($caja === null || (string) $caja === (string) $dispositivo->caja_id)
            && ($turno === null || (Str::isUuid($turno) && TurnoDeCaja::query()->whereKey($turno)->where('caja_id', $dispositivo->caja_id)->exists()));
        abort_unless($esSuya, 404);
    }
}

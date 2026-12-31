<?php

namespace Pos\Api;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use LogicException;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\DeUnLocal;
use Pos\Infrastructure\Permisos\Local;
use Symfony\Component\HttpFoundation\Response;

final readonly class ExigirPermiso
{
    private const string EN_EMPRESA = 'empresa';

    private const string EN_LOCAL = 'local';

    private const string SEGUN_LOCAL = 'segun_local';

    private const string EN_REGISTRO = 'registro';

    private const string EN_RELACION = 'relacion';

    private const string EN_ALGUN_LUGAR = 'algun_lugar';

    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public static function enEmpresa(Capacidad $capacidad): string
    {
        return self::regla($capacidad, self::EN_EMPRESA);
    }

    public static function enLocal(Capacidad $capacidad, string $campo = 'local_id'): string
    {
        return self::regla($capacidad, self::EN_LOCAL, $campo);
    }

    public static function segunLocal(Capacidad $capacidad, string $campo = 'local_id'): string
    {
        return self::regla($capacidad, self::SEGUN_LOCAL, $campo);
    }

    /** @param  class-string<Model>  $modelo */
    public static function enRegistro(Capacidad $capacidad, string $parametro, string $modelo): string
    {
        return self::regla($capacidad, self::EN_REGISTRO, $parametro, $modelo);
    }

    /** @param  class-string<Model>  $modelo */
    public static function enRelacion(Capacidad $capacidad, string $campo, string $modelo): string
    {
        return self::regla($capacidad, self::EN_RELACION, $campo, $modelo);
    }

    public static function enAlgunLugar(Capacidad ...$capacidades): string
    {
        return self::class.':'.implode('|', array_column($capacidades, 'value')).','.self::EN_ALGUN_LUGAR;
    }

    /** @param  Closure(Request): Response  $siguiente */
    public function handle(Request $peticion, Closure $siguiente, string $codigo, string $donde, string $nombre = '', string $modelo = ''): Response
    {
        $capacidades = array_map(Capacidad::from(...), explode('|', $codigo));
        $permisos = $this->asignaciones->permisosDe(PersonaActual::exigir());
        if (! array_any($capacidades, $permisos->tieneEnAlgunLugar(...))) {
            throw Problema::de(CodigoDeError::SinCapacidad);
        }
        if ($donde === self::EN_ALGUN_LUGAR) {
            return $siguiente($peticion);
        }
        $capacidad = $capacidades[0];

        $pedido = $peticion->input($nombre);
        $llegaComoDato = $donde === self::EN_LOCAL || ($donde === self::SEGUN_LOCAL && $pedido !== null);
        $localId = match (true) {
            $llegaComoDato => self::comoEntero($pedido) ?? throw Problema::de(CodigoDeError::DatosInvalidos, [$nombre => 'Elige un local.']),
            $donde === self::EN_REGISTRO => self::localDelRegistro($modelo, $peticion->route($nombre), CodigoDeError::NoEncontrado),
            $donde === self::EN_RELACION => self::localDelRegistro($modelo, self::comoEntero($pedido) ?? throw Problema::de(CodigoDeError::DatosInvalidos, [$nombre => 'Elige una opción.']), CodigoDeError::RelacionInvalida),
            default => null,
        };
        if (! $permisos->tiene($capacidad, $localId)) {
            throw Problema::de(CodigoDeError::SinCapacidad);
        }
        if ($llegaComoDato && ! Local::query()->whereKey($localId)->exists()) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }

        return $siguiente($peticion);
    }

    private static function regla(Capacidad $capacidad, string ...$partes): string
    {
        return self::class.':'.implode(',', [$capacidad->value, ...$partes]);
    }

    private static function localDelRegistro(string $clase, mixed $id, CodigoDeError $siFalta): ?int
    {
        $modelo = new $clase;
        if (! $modelo instanceof Model) {
            throw new LogicException("$clase no es un modelo.");
        }
        $esValido = $modelo->getKeyType() === 'int' ? self::comoEntero($id) !== null : Str::isUuid($id);
        $registro = $esValido ? $modelo->newQuery()->whereKey($id)->first() : null;
        if ($registro === null) {
            throw Problema::de($siFalta);
        }

        return $registro instanceof DeUnLocal ? $registro->localId() : self::comoEntero($registro->getAttribute('local_id'));
    }

    private static function comoEntero(mixed $valor): ?int
    {
        $entero = is_int($valor) || is_string($valor) ? filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return $entero === false ? null : $entero;
    }
}

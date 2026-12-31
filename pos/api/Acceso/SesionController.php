<?php

namespace Pos\Api\Acceso;

use Closure;
use Core\Auth\Acceso\Accesos;
use Core\Auth\PersonaActual;
use Illuminate\Http\JsonResponse;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class SesionController
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function __invoke(): JsonResponse
    {
        $persona = Persona::query()->with(['asignaciones.rol'])->findOrFail(PersonaActual::exigir());
        $permisos = $this->asignaciones->permisosDe($persona->id);
        $lugares = $persona->asignaciones->map(fn (AsignacionDeRol $asignacion): ?int => $asignacion->local_id);
        $enTodaLaEmpresa = $lugares->containsStrict(null);
        $locales = Local::query()->where('activo', true)->orderBy('nombre')
            ->when(! $enTodaLaEmpresa, fn ($consulta) => $consulta->whereKey($lugares))->get();

        return new JsonResponse([
            'id' => $persona->id,
            'nombre' => $persona->nombre,
            'correo' => Accesos::correoDe($persona->id),
            'segundo_factor' => Accesos::cuentaDe($persona->id)->segundo_factor_activo_en !== null,
            'rol' => $persona->asignaciones->first()?->rol->nombre,
            'capacidades' => self::codigos($permisos->tieneEnAlgunLugar(...)),
            'capacidades_de_empresa' => self::codigos(fn (Capacidad $capacidad): bool => $permisos->tiene($capacidad, null)),
            'toda_la_empresa' => $enTodaLaEmpresa,
            'ayuda_encendida' => Empresa::actual()->ayuda_encendida,
            'marca' => (object) Personalizacion::de('marca', 'colores', 'vocabulario'),
            'locales' => $locales->map(fn (Local $local): array => ['id' => $local->id, 'nombre' => $local->nombre, 'hora_corte' => substr($local->hora_corte, 0, 5)])->all(),
        ]);
    }

    /**
     * @param  Closure(Capacidad): bool  $tiene
     * @return list<string>
     */
    private static function codigos(Closure $tiene): array
    {
        return array_values(array_map(
            fn (Capacidad $capacidad): string => $capacidad->value,
            array_filter(Capacidad::cases(), $tiene),
        ));
    }
}

<?php

namespace Pos\Api\Acceso;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Core\Auth\Acceso\Accesos;
use Core\Auth\PersonaActual;
use Core\Notify\Correo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Permisos\AdministrarAsignaciones;
use Pos\Application\Permisos\AdministrarPersonas;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Persona;

final readonly class PersonasController
{
    public function __construct(private AdministrarPersonas $personas, private AdministrarAsignaciones $asignaciones, private AsignacionesGuardadas $guardadas) {}

    public function listar(Request $peticion): JsonResponse
    {
        $suyos = $this->localesQueAdministra();
        $consulta = self::conAsignaciones($suyos)
            ->when($suyos !== null, fn (Builder $personas) => $personas->whereHas('asignaciones', fn (Builder $asignaciones) => $asignaciones->whereIn('local_id', $suyos)));
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'puesto', 'usuario_pos']);

        return Pagina::de($peticion, $consulta, new Orden('usuarios', ['nombre' => 'asc']), fn (Persona $persona): array => self::presentar($persona, $suyos));
    }

    public function ver(int $usuario): JsonResponse
    {
        $suyos = $this->localesQueAdministra();
        $persona = self::conAsignaciones($suyos)
            ->when($suyos !== null, fn (Builder $personas) => $personas->whereIn('id', AsignacionDeRol::query()->select('usuario_id')->whereIn('local_id', $suyos)))
            ->findOrFail($usuario);

        return new JsonResponse([...self::presentar($persona, $suyos), 'correo' => $suyos === null ? Accesos::correoDe($usuario) : null]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'usuario_pos' => ['required', 'string', 'max:40'],
            'puesto' => ['nullable', 'string', 'max:80'],
            'documento' => ['nullable', 'string', 'max:15'],
            'telefono' => ['nullable', 'string', 'max:20'],
        ]);

        return new JsonResponse(self::presentar($this->personas->crear($datos)->refresh()), 201);
    }

    public function editar(Request $peticion, int $usuario): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'usuario_pos' => ['sometimes', 'required', 'string', 'max:40'],
            'puesto' => ['sometimes', 'nullable', 'string', 'max:80'],
            'documento' => ['sometimes', 'nullable', 'string', 'max:15'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:20'],
            'pide_pin' => ['sometimes', 'nullable', 'boolean:strict'],
            'autoriza_lo_propio' => ['sometimes', 'nullable', 'boolean:strict'],
        ]);
        $this->personas->editar($usuario, $datos);

        return $this->ver($usuario);
    }

    public function desactivar(Request $peticion, int $usuario): Response
    {
        $this->asignaciones->desactivar($usuario, Motivo::de($peticion));

        return response()->noContent();
    }

    public function activar(int $usuario): Response
    {
        $this->personas->activar($usuario);

        return response()->noContent();
    }

    public function ponerPin(Request $peticion, int $usuario): Response
    {
        $peticion->validate(['pin' => ['required', 'string', 'min:4', 'max:6']]);
        $pin = $peticion->string('pin')->value();
        if (preg_match('/\A[0-9]{4,6}\z/', $pin) !== 1) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['pin' => 'Usa de 4 a 6 números.']);
        }
        $this->personas->ponerPin($usuario, $pin);

        return response()->noContent();
    }

    public function darAcceso(Request $peticion, int $usuario): JsonResponse
    {
        $peticion->validate(['correo' => ['required', 'string', 'email', 'max:254']]);

        return new JsonResponse(['enlace' => $this->personas->crearEnlace($usuario, $peticion->string('correo')->value()), 'por_correo' => Correo::activo()], 201);
    }

    public function asignar(Request $peticion, int $usuario): JsonResponse
    {
        $peticion->validate(['rol_id' => ['required', 'integer:strict'], 'local_id' => ['nullable', 'integer:strict']]);
        $asignacion = $this->asignaciones->asignar(
            $usuario,
            $peticion->input('local_id') === null ? null : $peticion->integer('local_id'),
            $peticion->integer('rol_id'),
        );

        return new JsonResponse(self::presentarAsignacion($asignacion), 201);
    }

    public function retirar(Request $peticion, int $asignacion): Response
    {
        $this->asignaciones->retirar($asignacion, Motivo::de($peticion));

        return response()->noContent();
    }

    /** @return list<int>|null */
    private function localesQueAdministra(): ?array
    {
        return $this->guardadas->permisosDe(PersonaActual::exigir())->localesCon(Capacidad::UsuarioGestionar);
    }

    /**
     * @param  list<int>|null  $locales
     * @return Builder<Persona>
     */
    private static function conAsignaciones(?array $locales): Builder
    {
        return Persona::query()->with([
            'asignaciones' => fn ($asignaciones) => $asignaciones->when($locales !== null, fn ($suyas) => $suyas->whereIn('local_id', $locales)),
            'asignaciones.rol', 'asignaciones.local',
        ]);
    }

    /**
     * @param  list<int>|null  $locales
     * @return array<string, mixed>
     */
    private static function presentar(Persona $persona, ?array $locales = null): array
    {
        return [
            ...Arr::only($persona->attributesToArray(), ['id', 'nombre', 'puesto', 'usuario_pos', 'documento', 'telefono', 'activo', 'pide_pin', 'autoriza_lo_propio']),
            ...($locales === null ? [] : ['documento' => null]),
            'tiene_pin' => $persona->pin_hash !== null,
            'asignaciones' => $persona->asignaciones->map(self::presentarAsignacion(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function presentarAsignacion(AsignacionDeRol $asignacion): array
    {
        return [
            'id' => $asignacion->id,
            'rol_id' => $asignacion->rol_id,
            'rol' => $asignacion->rol->nombre,
            'local_id' => $asignacion->local_id,
            'local' => $asignacion->local?->nombre,
        ];
    }
}

<?php

namespace Pos\Api\Acceso;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Core\Auth\Acceso\Accesos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Permisos\AdministrarAsignaciones;
use Pos\Application\Permisos\AdministrarPersonas;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Persona;

final readonly class PersonasController
{
    public function __construct(private AdministrarPersonas $personas, private AdministrarAsignaciones $asignaciones) {}

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Persona::query()->with(['asignaciones.rol', 'asignaciones.local']);
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'puesto', 'usuario_pos']);

        return Pagina::de($peticion, $consulta, new Orden('usuarios', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $usuario): JsonResponse
    {
        $persona = Persona::query()->with(['asignaciones.rol', 'asignaciones.local'])->findOrFail($usuario);

        return new JsonResponse([...self::presentar($persona), 'correo' => Accesos::correoDe($usuario)]);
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

        return new JsonResponse(['enlace' => $this->personas->crearEnlace($usuario, $peticion->string('correo')->value())], 201);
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

    /** @return array<string, mixed> */
    private static function presentar(Persona $persona): array
    {
        return [
            ...Arr::only($persona->attributesToArray(), ['id', 'nombre', 'puesto', 'usuario_pos', 'documento', 'telefono', 'activo', 'pide_pin', 'autoriza_lo_propio']),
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

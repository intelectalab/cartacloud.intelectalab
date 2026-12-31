<?php

namespace Pos\Api\Acceso;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Permisos\AdministrarRoles;
use Pos\Domain\Permisos\AjustesDeSeguridad;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\Rol;
use Pos\Infrastructure\Permisos\RolesGuardados;

final readonly class RolesController
{
    public function __construct(private AdministrarRoles $administrar, private RolesGuardados $roles) {}

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Rol::query()->with('permisosVigentes');
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('roles', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $rol): JsonResponse
    {
        return new JsonResponse([
            ...self::presentar(Rol::query()->findOrFail($rol)),
            'capacidades' => array_map(fn (Capacidad $capacidad): string => $capacidad->value, $this->roles->capacidades($rol)),
        ]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'copiar_de' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:120'],
            'tope_descuento_bp' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:10000'],
            'tope_cortesia_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
            'tope_faltante_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
            'pide_pin' => ['sometimes', 'required', 'boolean:strict'],
            'autoriza_lo_propio' => ['sometimes', 'required', 'boolean:strict'],
        ]);
        $id = DB::transaction(function () use ($peticion): int {
            $rol = $this->administrar->copiar($peticion->integer('copiar_de'), $peticion->string('nombre')->value());
            $this->cambiarTopes($rol, $peticion);
            $this->cambiarSeguridad($rol, $peticion);

            return $rol->id;
        });

        return $this->ver($id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $rol): JsonResponse
    {
        $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'tope_descuento_bp' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:10000'],
            'tope_cortesia_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
            'tope_faltante_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
            'pide_pin' => ['sometimes', 'required', 'boolean:strict'],
            'autoriza_lo_propio' => ['sometimes', 'required', 'boolean:strict'],
        ]);
        DB::transaction(function () use ($peticion, $rol): void {
            $guardado = $this->roles->bloquear($rol);
            $nombre = trim($peticion->string('nombre', $guardado->nombre)->value());
            if ($nombre !== $guardado->nombre) {
                $this->administrar->renombrar($rol, $nombre);
            }
            $this->cambiarTopes($guardado, $peticion);
            $this->cambiarSeguridad($guardado, $peticion);
        });

        return $this->ver($rol);
    }

    public function darPermiso(Request $peticion, int $rol): Response
    {
        $this->administrar->darCapacidad($rol, self::capacidad($peticion));

        return response()->noContent();
    }

    public function retirarPermiso(Request $peticion, int $rol): Response
    {
        $this->administrar->retirarCapacidad($rol, self::capacidad($peticion), Motivo::de($peticion));

        return response()->noContent();
    }

    public function archivar(Request $peticion, int $rol): Response
    {
        $this->administrar->archivar($rol, Motivo::de($peticion));

        return response()->noContent();
    }

    public function capacidades(): JsonResponse
    {
        return new JsonResponse(['datos' => DB::table('capacidad')->orderBy('grupo')->orderBy('descripcion')
            ->get(['codigo', 'grupo', 'descripcion', 'sensible', 'alcance'])]);
    }

    private function cambiarTopes(Rol $rol, Request $peticion): void
    {
        $antes = $rol->topes();
        $topes = new Topes(
            $peticion->integer('tope_descuento_bp', $antes->descuentoBp),
            $peticion->integer('tope_cortesia_cent', $antes->cortesiaCent),
            $peticion->integer('tope_faltante_cent', $antes->faltanteCent),
        );
        if ($topes != $antes) {
            $this->administrar->cambiarTopes($rol->id, $topes);
        }
    }

    private function cambiarSeguridad(Rol $rol, Request $peticion): void
    {
        $ajustes = new AjustesDeSeguridad(
            $peticion->boolean('pide_pin', $rol->pide_pin),
            $peticion->boolean('autoriza_lo_propio', $rol->autoriza_lo_propio),
        );
        if ($ajustes->comoDatos() !== $rol->ajustes()->comoDatos()) {
            $this->administrar->cambiarSeguridad($rol->id, $ajustes);
        }
    }

    private static function capacidad(Request $peticion): Capacidad
    {
        $peticion->validate(['permiso' => ['required', 'string', 'max:60']]);

        return Capacidad::tryFrom($peticion->string('permiso')->value())
            ?? throw Problema::de(CodigoDeError::DatosInvalidos, ['permiso' => 'Elige un permiso de la lista.']);
    }

    /** @return array<string, mixed> */
    private static function presentar(Rol $rol): array
    {
        return [
            ...Arr::only($rol->attributesToArray(), ['id', 'nombre', 'de_fabrica', 'tope_descuento_bp', 'tope_cortesia_cent', 'tope_faltante_cent', 'pide_pin', 'autoriza_lo_propio']),
            'activo' => $rol->archivado_en === null,
            'sin_tope' => array_map(
                fn (string $tope): string => "tope_$tope",
                array_keys(array_filter(Topes::SIN_LIMITE, fn (Capacidad $capacidad): bool => $rol->permisosVigentes->contains('capacidad', $capacidad->value))),
            ),
        ];
    }
}

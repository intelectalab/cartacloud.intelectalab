<?php

namespace Pos\Api\Interno;

use Core\Auth\Interno\EmpresasDelEquipo;
use Core\Auth\Interno\RegistroDelEquipo;
use Core\Billing\EstadoDeSuscripcion;
use Core\Billing\Suscripcion;
use Core\Notify\Correo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Pos\Application\Empresas\AbrirEmpresa;
use Pos\Application\Empresas\DuenoDeEmpresa;
use Pos\Application\Empresas\ExportarEmpresa;
use Pos\Application\Empresas\VigilarLocales;
use Pos\Infrastructure\IA\GastoDelMes;
use Pos\Infrastructure\Suscripcion\FichaDeEmpresa;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmpresasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'plan' => ['nullable', 'string', 'in:mostrador,local,cadena'],
            'estado' => ['nullable', 'string', 'in:prueba,activa,en_gracia,solo_lectura,suspendida,baja'],
            'sin_facturar' => ['nullable', 'string', 'in:si,no'],
        ]);
        $empresas = EmpresasDelEquipo::enCada(function () use ($peticion): ?array {
            $empresa = FichaDeEmpresa::resumen();

            return self::cumple($peticion, $empresa) ? $empresa : null;
        });

        return new JsonResponse(['datos' => array_values(array_filter($empresas))]);
    }

    /** @param  array<string, mixed>  $empresa */
    private static function cumple(Request $peticion, array $empresa): bool
    {
        $alta = Carbon::parse((string) $empresa['creado_en'])->timezone('America/Lima')->toDateString();
        $pide = fn (string $filtro): ?string => $peticion->filled($filtro) ? $peticion->string($filtro)->value() : null;

        return $alta >= ($pide('desde') ?? $alta)
            && $alta <= ($pide('hasta') ?? $alta)
            && $empresa['plan'] === ($pide('plan') ?? $empresa['plan'])
            && $empresa['estado_suscripcion'] === ($pide('estado') ?? $empresa['estado_suscripcion'])
            && ($pide('sin_facturar') === null || VigilarLocales::hayAlguno() === ($pide('sin_facturar') === 'si'));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'ruc' => ['required', 'string', 'regex:/^[12]\d{10}\z/'],
            'razon_social' => ['required', 'string', 'max:200'],
            'plan' => ['required', 'string', 'in:mostrador,local,cadena'],
            'nombre' => ['required', 'string', 'max:120'],
            'correo' => ['required', 'string', 'email', 'max:254'],
            'estado_suscripcion' => ['required', 'string', 'in:prueba,activa'],
            'mensualidad_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000'],
            'firmada_en' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $empresa = AbrirEmpresa::crear(
            $peticion->string('ruc')->value(),
            $peticion->string('razon_social')->value(),
            $peticion->string('plan')->value(),
            $peticion->string('nombre')->value(),
            $peticion->string('correo')->value(),
            RegistroDelEquipo::quien(),
            EstadoDeSuscripcion::from($peticion->string('estado_suscripcion')->value()),
            $peticion->filled('mensualidad_cent') ? $peticion->integer('mensualidad_cent') : null,
            $peticion->filled('firmada_en') ? $peticion->string('firmada_en')->value() : null,
        );

        return new JsonResponse(['id' => $empresa->id, 'direccion' => $empresa->direccion, 'vence_en_horas' => config()->integer('acceso.horas_de_enlace'), 'por_correo' => Correo::activo()], 201);
    }

    public function ver(int $empresa): JsonResponse
    {
        return new JsonResponse(EmpresasDelEquipo::en($empresa, self::ficha(...)));
    }

    public function cambiarSuscripcion(Request $peticion, int $empresa): JsonResponse
    {
        $peticion->validate([
            'plan' => ['sometimes', 'required', 'string', 'in:mostrador,local,cadena'],
            'estado_suscripcion' => ['sometimes', 'required', 'string', 'in:prueba,activa,en_gracia,solo_lectura,suspendida,baja'],
            'mensualidad_cent' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:100000000'],
            'motivo' => ['required', 'string', 'max:200'],
        ]);
        /** @var array{plan?: string, estado_suscripcion?: string, mensualidad_cent?: int|null} $cambios */
        $cambios = $peticion->only(['plan', 'estado_suscripcion', 'mensualidad_cent']);

        return new JsonResponse(EmpresasDelEquipo::en($empresa, function () use ($cambios, $peticion): array {
            Suscripcion::cambiar($cambios, $peticion->string('motivo')->value(), RegistroDelEquipo::quien());

            return self::ficha();
        }));
    }

    public function enlazarDueno(int $empresa): JsonResponse
    {
        return new JsonResponse([
            'direccion' => EmpresasDelEquipo::en($empresa, DuenoDeEmpresa::enlazar(...)),
            'vence_en_horas' => config()->integer('acceso.horas_de_enlace'),
            'por_correo' => Correo::activo(),
        ], 201);
    }

    public function exportar(Request $peticion, int $empresa): BinaryFileResponse
    {
        $peticion->validate(['motivo' => ['required', 'string', 'max:200']]);
        [$ruta, $nombre] = EmpresasDelEquipo::en($empresa, fn (): array => [
            ExportarEmpresa::crear($peticion->string('motivo')->value(), RegistroDelEquipo::quien()),
            Str::slug((string) FichaDeEmpresa::resumen()['razon_social']),
        ]);

        return response()->download($ruta, "$nombre-".now('America/Lima')->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** @return array<string, mixed> */
    private static function ficha(): array
    {
        return [
            ...FichaDeEmpresa::resumen(),
            'locales_detalle' => FichaDeEmpresa::locales(),
            'administrador' => DuenoDeEmpresa::ver(),
            'cambios' => FichaDeEmpresa::cambios(),
            'ia' => GastoDelMes::deLaEmpresa(),
            'permite_guardar' => Suscripcion::estado()->permiteGuardar(),
        ];
    }
}

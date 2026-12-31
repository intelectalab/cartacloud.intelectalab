<?php

namespace Tests\Cadena\Servidor;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Cadena\MesDeRegalia;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Costeo\Calendario;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Costeo\Servidor\Api\CostosPorApi;
use Tests\Reportes\Cuenta;

final class Marca
{
    public static function mesPasado(string $dia = ''): string
    {
        return MesDeRegalia::anteriorA(Calendario::hoy()).$dia;
    }

    public static function finDelMesPasado(): string
    {
        return (string) MesDeRegalia::de(self::mesPasado(), '2026-01-01')?->hasta;
    }

    public static function duenos(EmpresaDePrueba $matriz, EmpresaDePrueba $franquiciado): void
    {
        foreach ([[$matriz, 'Marca'], [$franquiciado, 'Franco']] as [$empresa, $nombre]) {
            Entrada::persona($empresa->id, $nombre, RolDeFabrica::Dueno);
        }
    }

    public static function pedir(string $metodo, string $ruta, array $datos = [], string $quien = 'Marca'): TestResponse
    {
        return CostosPorApi::pedir($metodo, $ruta, $datos, $quien);
    }

    /** @param  array<string, mixed>  $cambios */
    public static function invitar(array $cambios = []): string
    {
        return self::pedir('POST', 'franquicias/invitaciones', [
            'nombre' => 'Franquicia Norte', 'ruc' => '20222222222', 'regalia_bp' => 600, 'marketing_bp' => 200, 'desde' => '2026-01-01', ...$cambios,
        ])->assertCreated()->json('codigo');
    }

    public static function unir(bool $comparte = true): int
    {
        self::pedir('POST', 'mi-marca', ['codigo' => self::invitar(), 'comparte_reportes' => $comparte], 'Franco')->assertNoContent();

        return self::pedir('GET', 'franquicias')->assertOk()->json('datos.0.id');
    }

    public static function vender(EmpresaDePrueba $empresa, string $dia, int $valorCent, int $igvCent = 0): void
    {
        Tenancy::ejecutarComo($empresa->id, fn (): string => Cuenta::cobrada($empresa->localId, $dia, "$dia 18:00+00")->con(null, 'Plato', 1, $valorCent, $igvCent));
    }

    /** @return list<array{accion: string, usuario_id: int|null}> */
    public static function bitacora(EmpresaDePrueba $empresa, string $empiezaPor): array
    {
        return Tenancy::ejecutarComo($empresa->id, fn (): array => DB::table('auditoria')->where('accion', 'like', "$empiezaPor%")->orderBy('id')
            ->get(['accion', 'usuario_id'])->map(fn (object $fila): array => (array) $fila)->all());
    }
}

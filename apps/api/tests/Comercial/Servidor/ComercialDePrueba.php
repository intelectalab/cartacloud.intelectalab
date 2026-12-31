<?php

namespace Tests\Comercial\Servidor;

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Application\Comercial\AdministrarCombos;
use Pos\Application\Comercial\AdministrarPromociones;
use Pos\Application\Comercial\AdministrarReglasDeMaridaje;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Producto;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;

final class ComercialDePrueba
{
    /** @param  array<string, mixed>  $datos */
    public static function pedir(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
    {
        return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** @return array{categoria: int, pollo: int, papas: int, gaseosa: int, chicha: int} */
    public static function platos(EmpresaDePrueba $empresa): array
    {
        return Tenancy::ejecutarComo($empresa->id, function (): array {
            $categoria = Categoria::query()->create(['nombre' => 'Pollos'])->id;
            $plato = fn (string $nombre): int => Producto::query()->create(['nombre' => $nombre, 'categoria_id' => $categoria])->id;

            return ['categoria' => $categoria, 'pollo' => $plato('Pollo'), 'papas' => $plato('Papas'), 'gaseosa' => $plato('Gaseosa'), 'chicha' => $plato('Chicha')];
        });
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public static function promocion(array $cambios = []): array
    {
        return ['nombre' => 'Martes 2x1', 'tipo' => 'porcentaje', 'desde' => now('America/Lima')->toDateString(), 'regla' => ['porcentaje_bp' => 1000], ...$cambios];
    }

    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        return $empresa->con(...Tenancy::ejecutarComo($empresa->id, function () use ($empresa): array {
            PersonaActual::fijar((int) $empresa->usuarioId);
            $producto = Producto::query()->findOrFail($empresa->productoId);
            $otro = Producto::query()->create(['nombre' => 'Chicha', 'categoria_id' => $producto->categoria_id])->id;
            $ids = [
                'modificadorId' => Modificador::query()->where('grupo_id', $empresa->grupoId)->value('id'),
                'comboId' => AdministrarCombos::crear(['nombre' => 'Combo', 'categoria_id' => $producto->categoria_id], [['producto_id' => $producto->id, 'cantidad_mil' => 1000, 'sustitutos' => []]])->id,
                'promocionId' => AdministrarPromociones::crear(self::promocion())->id,
                'reglaId' => AdministrarReglasDeMaridaje::crear(['producto_id' => $producto->id, 'sugerir_producto_id' => $otro])->id,
            ];
            PersonaActual::olvidar();

            return $ids;
        }));
    }

    /** @return list<string> */
    public static function bitacora(EmpresaDePrueba $empresa): array
    {
        return Tenancy::ejecutarComo($empresa->id, fn (): array => DB::table('auditoria')->whereNotNull('objeto_tipo')->whereLike('accion', 'acceso.%', not: true)->whereLike('accion', 'cliente%', not: true)->orderBy('id')->pluck('accion')->all());
    }
}

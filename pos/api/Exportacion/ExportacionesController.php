<?php

namespace Pos\Api\Exportacion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Pos\Application\Reportes\AccionDeReportes;
use Pos\Domain\Reportes\TipoDeDato;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Proveedor;
use Pos\Infrastructure\Exportacion\Columna;
use Pos\Infrastructure\Exportacion\Documento;
use Pos\Infrastructure\Exportacion\Formato;
use Pos\Infrastructure\Exportacion\Hoja;
use Pos\Infrastructure\Exportacion\Valores;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class ExportacionesController
{
    private const array FILTROS_PROPIOS = [
        'activo', 'caja_id', 'categoria_id', 'causa', 'clase', 'entrega_desde', 'entrega_hasta', 'es_preparacion', 'estado', 'importe_desde', 'importe_hasta', 'insumo_id',
        'lista_precio_id', 'modo_descarga', 'por_comprar', 'por_recibir', 'proveedor_id', 'q', 'registrado_por', 'tipo', 'tipo_comprobante', 'vence_desde', 'vence_hasta',
    ];

    public function __construct(private ConsultaInterna $consulta) {}

    public function __invoke(Request $peticion): Response
    {
        $peticion->validate([
            'reporte' => ['required', Rule::enum(Reporte::class)],
            'formato' => ['required', Rule::enum(Formato::class)],
            'local_id' => ['nullable', 'integer:strict', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'filtros' => ['nullable', 'array', 'max:12'],
            'filtros.*' => ['nullable', 'string', 'max:120'],
        ]);
        $reporte = Reporte::from($peticion->string('reporte')->value());
        $formato = Formato::from($peticion->string('formato')->value());
        $localId = $peticion->filled('local_id') && ! $reporte->esDeLaEmpresa() ? $peticion->integer('local_id') : null;
        $hoy = Calendario::diaOperativoDe($localId);
        $periodo = $reporte->usaPeriodo() ? [
            'desde' => $peticion->filled('desde') ? $peticion->string('desde')->value() : $hoy,
            'hasta' => $peticion->filled('hasta') ? $peticion->string('hasta')->value() : $hoy,
        ] : [];
        /** @var array<string, string> $propios */
        $propios = array_filter($peticion->collect('filtros')->only(self::FILTROS_PROPIOS)->all(), fn (mixed $valor): bool => is_string($valor) && $valor !== '');
        $filtros = [...$propios, ...$periodo, ...($localId === null ? [] : ['local_id' => (string) $localId])];

        $documento = new Documento(
            $reporte->titulo(),
            self::nombreDeLaEmpresa(),
            self::contexto($localId, $periodo, $propios),
            Persona::query()->findOrFail(PersonaActual::exigir())->nombre,
            new DateTimeImmutable('now', new DateTimeZone(Calendario::ZONA)),
            $this->hojas($reporte, $filtros, $formato->filasComoMaximo()),
        );
        if ($documento->filas() > $formato->filasComoMaximo()) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['formato' => $formato === Formato::Pdf
                ? 'Son muchos registros para un PDF. Descárgalo en Excel o elige menos días.'
                : 'Son muchos registros para un solo archivo. Elige menos días.']);
        }
        $archivo = $formato->escribir($documento);
        Bitacora::registrar(AccionDeReportes::Exportar, 'reporte', $reporte->value, [
            'reporte' => $reporte->titulo(), 'formato' => $formato->value, 'registros' => $documento->filas(), ...$periodo,
        ], $localId);
        $nombre = Str::slug($reporte->titulo()).'-'.$documento->creadoEn->format('Y-m-d').'.'.$formato->extension();

        return new Response($archivo, 200, [
            'Content-Type' => $formato->tipo(),
            'Content-Disposition' => "attachment; filename=\"$nombre\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<string, string>  $filtros
     * @return list<Hoja>
     */
    private function hojas(Reporte $reporte, array $filtros, int $maximo): array
    {
        $hojas = [];
        foreach ($reporte->hojas() as [$nombre, $ruta, $campo, $columnas]) {
            $filas = $this->consulta->filas($ruta, $campo, $filtros, $maximo);
            $visibles = array_values(array_filter($columnas, fn (Columna $columna): bool => $filas === []
                || array_any($filas, fn (array $fila): bool => $columna->valor($fila) !== null)));
            $hojas[] = new Hoja($nombre, $visibles, array_map(
                fn (array $fila): array => array_map(fn (Columna $columna): int|string|null => $columna->valor($fila), $visibles),
                $filas,
            ));
        }

        return $hojas;
    }

    private static function nombreDeLaEmpresa(): string
    {
        $empresa = Empresa::actual();

        return ($empresa->nombre_comercial ?? $empresa->razon_social).' · RUC '.$empresa->ruc;
    }

    /**
     * @param  array{desde?: string, hasta?: string}  $periodo
     * @param  array<string, string>  $propios
     * @return list<string>
     */
    private static function contexto(?int $localId, array $periodo, array $propios): array
    {
        $dia = fn (string $dia): string => Valores::escrito($dia, TipoDeDato::Dia);
        $lineas = [$localId === null ? 'Toda la empresa' : 'Local: '.Local::query()->whereKey($localId)->value('nombre')];
        if (isset($periodo['desde'], $periodo['hasta'])) {
            $lineas[] = $periodo['desde'] === $periodo['hasta'] ? 'Día: '.$dia($periodo['desde']) : "Del {$dia($periodo['desde'])} al {$dia($periodo['hasta'])}";
        }
        if (isset($propios['q'])) {
            $lineas[] = 'Búsqueda: '.$propios['q'];
        }
        if (isset($propios['proveedor_id']) && ctype_digit($propios['proveedor_id'])) {
            $lineas[] = 'Proveedor: '.Proveedor::query()->whereKey($propios['proveedor_id'])->value('razon_social');
        }
        if (array_diff(array_keys($propios), ['q', 'proveedor_id']) !== []) {
            $lineas[] = 'Solo lo que elegiste en el filtro de la pantalla';
        }

        return $lineas;
    }
}

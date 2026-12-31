<?php

namespace Pos\Application\Sitio;

use Core\Auth\Interno\RegistroDelEquipo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Application\Interno\AccionInterna;
use Pos\Domain\Reportes\CeldaDeCsv;
use Pos\Infrastructure\Sitio\Prospecto;
use RuntimeException;

final class DescargarInteresados
{
    private const string MARCA_UTF8 = "\xEF\xBB\xBF";

    private const array COLUMNAS = [
        'Llegó' => 'creado_en', 'Etapa' => 'estado', 'Local' => 'local_nombre', 'Nombre' => 'nombre', 'Teléfono' => 'telefono', 'Correo' => 'correo',
        'Locales' => 'locales', 'Tipo de negocio' => 'tipo_negocio', 'Sistema actual' => 'sistema_actual', 'Plan' => 'plan_interes', 'Origen' => 'origen',
        'Página' => 'pagina_origen', 'Acepta novedades' => 'consentimiento_marketing', 'Motivo de pérdida' => 'motivo_perdida',
        'Próximo contacto' => 'proximo_contacto', 'Mensaje' => 'mensaje',
    ];

    private const array NOMBRES = [
        'estado' => ['nuevo' => 'Nuevo', 'contactado' => 'Contactado', 'demo' => 'Con demo', 'cliente' => 'Cliente', 'perdido' => 'Perdido'],
        'motivo_perdida' => [
            'precio' => 'Le pareció caro', 'falta_funcion' => 'Le falta una función', 'se_quedo_con_su_sistema' => 'Se quedó con su sistema',
            'no_contesto' => 'No contestó', 'cerro_local' => 'Cerró su local', 'otro' => 'Otro motivo',
        ],
        'locales' => ['1' => 'Un local', '2-4' => 'De 2 a 4 locales', '5+' => '5 locales o más', 'aun_no' => 'Aún no abre'],
    ];

    /**
     * @param  Builder<Prospecto>  $consulta
     * @param  array<string, string>  $filtros
     */
    public static function crear(Builder $consulta, array $filtros): string
    {
        return DB::transaction(function () use ($consulta, $filtros): string {
            $archivo = fopen('php://temp', 'w+') ?: throw new RuntimeException('No se pudo preparar la descarga.');
            fwrite($archivo, self::MARCA_UTF8);
            fputcsv($archivo, array_keys(self::COLUMNAS), escape: '', eol: "\r\n");
            $filas = 0;
            foreach ($consulta->orderByDesc('id')->cursor() as $prospecto) {
                fputcsv($archivo, self::fila($prospecto), escape: '', eol: "\r\n");
                $filas++;
            }
            RegistroDelEquipo::anotar(AccionInterna::DescargarInteresados, 'prospecto', ['filas' => $filas, 'filtros' => Arr::except($filtros, 'q'), 'con_busqueda' => isset($filtros['q'])]);
            rewind($archivo);
            $contenido = (string) stream_get_contents($archivo);
            fclose($archivo);

            return $contenido;
        });
    }

    /** @return list<string> */
    private static function fila(Prospecto $prospecto): array
    {
        return array_values(array_map(function (string $columna) use ($prospecto): string {
            $valor = $prospecto->getAttribute($columna);

            return CeldaDeCsv::escribir(match (true) {
                $columna === 'creado_en' => Carbon::parse($prospecto->creado_en)->timezone('America/Lima')->format('Y-m-d H:i'),
                is_string($valor) => self::NOMBRES[$columna][$valor] ?? $valor,
                default => $valor,
            });
        }, self::COLUMNAS));
    }
}

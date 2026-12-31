<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Persona;

final readonly class DatosDelLocal
{
    private const array SECCIONES_DEL_POS = ['marca', 'colores', 'vocabulario', 'documentos'];

    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    /** @return array<string, list<array<string, mixed>>> */
    public function para(Dispositivo $dispositivo): array
    {
        $localId = $dispositivo->local_id;
        $cajaId = $dispositivo->caja_id;
        $listas = self::tabla('lista_precio')->where(fn (Builder $lista) => $lista->whereNull('local_id')->orWhere('local_id', $localId));
        $combos = self::tabla('producto')->select('id')->where('activo', true)->where('tipo', 'combo');
        $componentes = self::tabla('combo_componente')->whereIn('combo_id', $combos);

        return [
            'empresa' => self::filas(DB::table('empresa')->where('id', Tenancy::actual()),
                ['id', 'ruc', 'razon_social', 'nombre_comercial', 'zona_horaria', 'estado_suscripcion', 'ayuda_encendida']),
            'personalizacion' => self::personalizacion(),
            'local' => self::filas(self::tabla('local')->where('id', $localId), [
                'id', 'nombre', 'direccion', 'ubigeo', 'codigo_sunat', DB::raw("to_char(hora_corte, 'HH24:MI') as hora_corte"),
                'recargo_consumo_bp', 'recargo_texto', 'modo_mostrador', 'horas_sin_subir', 'confirma_mozo',
            ]),
            'caja' => self::filas(self::tabla('caja')->where('local_id', $localId)->where('activa', true)->orderBy('id'), ['id', 'nombre']),
            'ambiente' => self::filas($this->ambientes($localId)->orderBy('orden')->orderBy('id'), ['id', 'nombre', 'orden', 'caja_id']),
            'mesa' => self::filas(self::tabla('mesa')->where('activa', true)->whereIn('ambiente_id', $this->ambientes($localId)->select('id'))->orderBy('id'),
                ['id', 'ambiente_id', 'numero', 'capacidad', 'forma', 'pos_x', 'pos_y']),
            'area_preparacion' => self::filas(self::tabla('area_preparacion')->where('local_id', $localId)->where('activa', true)->orderBy('id'),
                ['id', 'nombre', 'umbral_alerta_seg', 'umbral_critico_seg', 'usa_pantalla']),
            'impresora' => self::filas(self::tabla('impresora')->where('local_id', $localId)->where('activa', true)->orderBy('id'),
                ['id', 'nombre', DB::raw('host(ip) as ip'), 'puerto', 'ancho_mm', 'area_preparacion_id', 'uso', 'abre_cajon']),
            'categoria' => self::filas(self::tabla('categoria')->where('activa', true)->orderBy('orden')->orderBy('id'), ['id', 'nombre', 'orden']),
            'producto' => self::filas(self::tabla('producto')->where('activo', true)->orderBy('id'), [
                'id', 'categoria_id', 'variante_de_id', 'tipo', 'nombre', 'descripcion', 'codigo_sunat', 'afectacion_igv',
                'area_preparacion_id', 'tanda_sugerida', 'foto_url', 'aplica_icbper',
            ]),
            'modificador_grupo' => self::filas(self::tabla('modificador_grupo')->where('activo', true)->orderBy('id'), ['id', 'nombre', 'minimo', 'maximo']),
            'modificador' => self::filas(self::tabla('modificador')->where('activo', true)->orderBy('id'), ['id', 'grupo_id', 'nombre', 'precio_cent']),
            'producto_modificador_grupo' => self::filas(self::tabla('producto_modificador_grupo')->where('activo', true)
                ->orderBy('producto_id')->orderBy('orden')->orderBy('grupo_id'), ['producto_id', 'grupo_id', 'orden']),
            'combo_componente' => self::filas((clone $componentes)->orderBy('id'), ['id', 'combo_id', 'producto_id', 'cantidad_mil']),
            'combo_sustituto' => self::filas(self::tabla('combo_sustituto')->whereIn('componente_id', (clone $componentes)->select('id'))
                ->orderBy('componente_id')->orderBy('producto_id'), ['componente_id', 'producto_id', 'recargo_cent']),
            'lista_precio' => self::filas((clone $listas)->orderBy('id'), ['id', 'nombre', 'canal', 'local_id']),
            'precio' => self::filas(self::preciosUtiles()->whereIn('lista_precio_id', (clone $listas)->select('id'))->orderBy('id'),
                ['id', 'lista_precio_id', 'producto_id', 'precio_cent', self::instante('vigente_desde')]),
            'agotado' => self::filas(self::tabla('agotado')->where('local_id', $localId)->whereNull('hasta')->orderBy('id'), ['id', 'producto_id', self::instante('desde')]),
            ...self::tasas(),
            'serie_comprobante' => self::filas(self::tabla('serie_comprobante')->where('caja_id', $cajaId)->where('estado', 'activa')->orderBy('serie'),
                ['id', 'tipo', 'serie', 'ultimo_correlativo_recibido', 'estado']),
            'turno_caja' => self::filas(self::tabla('turno_caja')->where('caja_id', $cajaId)->where('estado', 'abierto'),
                ['id', 'dia_operativo', 'abierto_por', self::instante('abierto_en'), 'fondo_cent']),
            'usuario' => $this->personas($localId),
        ];
    }

    private function ambientes(int $localId): Builder
    {
        return self::tabla('ambiente')->where('local_id', $localId)->where('activo', true);
    }

    private static function preciosUtiles(): Builder
    {
        return self::tabla('precio')->whereNull('anulado_en')
            ->whereIn('producto_id', self::tabla('producto')->select('id')->where('activo', true))
            ->where(fn (Builder $precio) => $precio->whereRaw('vigente_desde > now()')->orWhereNotExists(
                fn (Builder $posterior) => $posterior->from('precio as posterior')->whereColumn('posterior.tenant_id', 'precio.tenant_id')
                    ->whereColumn('posterior.lista_precio_id', 'precio.lista_precio_id')->whereColumn('posterior.producto_id', 'precio.producto_id')
                    ->whereNull('posterior.anulado_en')->whereRaw('posterior.vigente_desde <= now()')
                    ->whereColumn('posterior.vigente_desde', '>', 'precio.vigente_desde'),
            ));
    }

    /** @return array{empresa_regimen: list<array<string, mixed>>, tasa_impuesto: list<array<string, mixed>>} */
    private static function tasas(): array
    {
        $hoy = Carbon::now(Calendario::ZONA);
        $limite = $hoy->copy()->addDays(config()->integer('dispositivos.dias_de_tasas_futuras'))->toDateString();
        $regimenes = self::vigentesHasta(self::tabla('empresa_regimen'), $hoy->toDateString(), $limite, ['regimen', 'vigente_desde']);
        $tasas = [];
        foreach (array_unique([...array_column($regimenes, 'regimen'), 'icbper']) as $regimen) {
            $tasas = [...$tasas, ...self::vigentesHasta(DB::table('tasa_impuesto')->where('regimen', $regimen), $hoy->toDateString(), $limite,
                ['regimen', 'vigente_desde', 'vigente_hasta', 'tasa_bp', 'monto_unidad_cent'])];
        }

        return ['empresa_regimen' => $regimenes, 'tasa_impuesto' => $tasas];
    }

    /**
     * @param  list<string>  $columnas
     * @return list<array<string, mixed>>
     */
    private static function vigentesHasta(Builder $consulta, string $hoy, string $limite, array $columnas): array
    {
        $vigente = (clone $consulta)->where('vigente_desde', '<=', $hoy)->max('vigente_desde');

        return self::filas($consulta->where('vigente_desde', '>=', $vigente ?? $hoy)->where('vigente_desde', '<=', $limite)->orderBy('vigente_desde'), $columnas);
    }

    /** @return list<array<string, mixed>> */
    private static function personalizacion(): array
    {
        return array_map(
            fn (array $fila): array => [...$fila, 'valores' => json_decode((string) $fila['valores'], flags: JSON_THROW_ON_ERROR)],
            self::filas(self::tabla('personalizacion')->whereIn('seccion', self::SECCIONES_DEL_POS)->orderBy('seccion'), ['seccion', 'valores']),
        );
    }

    /** @return list<array<string, mixed>> */
    private function personas(int $localId): array
    {
        $personas = Persona::query()->where('activo', true)->orderBy('id')
            ->whereHas('asignaciones', fn ($asignadas) => $asignadas->where(fn ($lugar) => $lugar->whereNull('local_id')->orWhere('local_id', $localId)))->get();
        $filas = [];
        foreach ($personas as $persona) {
            $permisos = $this->asignaciones->permisosDe($persona->id);
            $suyas = array_values(array_filter(Capacidad::cases(), fn (Capacidad $capacidad): bool => $permisos->tiene($capacidad, $localId)));
            if ($permisos->capacidadesEn($localId) === []) {
                continue;
            }
            $filas[] = [
                ...$persona->only(['id', 'nombre', 'usuario_pos', 'puesto', 'pin_hash', 'pin_sal', 'pin_iteraciones']),
                'pide_pin' => $permisos->pidePin($localId),
                'capacidades' => array_column($suyas, 'value'),
                'autoriza_lo_propio' => array_column(array_filter($suyas, fn (Capacidad $capacidad): bool => $permisos->puedeAutorizarse($capacidad, $localId)), 'value'),
                'topes' => $permisos->topesEn($localId)->comoDatos(),
            ];
        }

        return $filas;
    }

    private static function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where("$tabla.tenant_id", Tenancy::actual());
    }

    /** @param  literal-string  $columna */
    private static function instante(string $columna): Expression
    {
        return DB::raw("to_char($columna at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.MS\"Z\"') as $columna");
    }

    /**
     * @param  list<string|Expression>  $columnas
     * @return list<array<string, mixed>>
     */
    private static function filas(Builder $consulta, array $columnas): array
    {
        return array_values($consulta->get($columnas)->map(fn (object $fila): array => (array) $fila)->all());
    }
}

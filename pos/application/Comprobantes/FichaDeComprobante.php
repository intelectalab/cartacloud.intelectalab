<?php

namespace Pos\Application\Comprobantes;

use Illuminate\Support\Carbon;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Domain\Comprobantes\ExplicacionDeEnvio;
use Pos\Infrastructure\Comprobantes\Archivo;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Credencial;
use Pos\Infrastructure\Comprobantes\Detalle;
use Pos\Infrastructure\Comprobantes\Envio;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final class FichaDeComprobante
{
    private const int CIFRAS = 8;

    /** @return array<string, mixed> */
    public static function de(Comprobante $comprobante): array
    {
        return [
            ...$comprobante->only([
                'id', 'local_id', 'venta_id', 'tipo', 'serie', 'correlativo', 'regimen_igv', 'cliente_tipo_doc', 'cliente_num_doc', 'cliente_nombre',
                'total_gravado_cent', 'total_exonerado_cent', 'total_inafecto_cent', 'total_igv_cent', 'total_icbper_cent', 'total_recargo_cent', 'importe_total_cent',
                'motivo_codigo', 'motivo_nota', 'envio_detenido',
            ]),
            'numero' => self::numero($comprobante),
            'emitido_en' => self::utc($comprobante->emitido_en),
            'estado' => $comprobante->estado->value,
        ];
    }

    /** @return array<string, mixed> */
    public static function completa(Comprobante $comprobante): array
    {
        $original = $comprobante->original();
        $enResumen = $comprobante->vaEnResumen();
        $envios = Envio::query()->where('comprobante_id', $comprobante->id)->orderByDesc('intento')->get();
        $baja = Baja::ultimaDe($comprobante->id);
        $resumen = self::resumenDe($comprobante);
        $detenido = $comprobante->envio_detenido ?? $resumen?->envio_detenido;
        $explicacion = ExplicacionDeEnvio::de($comprobante->estado, $enResumen, self::envioEncendido(), $detenido, $envios->count());
        $de = ['comprobante_id' => $comprobante->id];

        return [
            ...self::de($comprobante),
            'envio_detenido' => $detenido,
            'cliente_direccion' => $comprobante->cliente_direccion,
            'local' => Local::query()->whereKey($comprobante->local_id)->value('nombre'),
            'emisor' => self::emisor($comprobante),
            'lineas' => $comprobante->lineas()->reject(fn (Detalle $linea): bool => $linea->es_recargo_consumo)->map(fn (Detalle $linea): array => $linea->only([
                'orden', 'descripcion', 'cantidad_mil', 'unidad', 'precio_unit_cent', 'valor_venta_cent', 'igv_cent', 'tasa_bp', 'afectacion_igv', 'icbper_bolsas',
            ]))->values()->all(),
            'que_paso' => $explicacion->quePaso,
            'que_hacer' => $explicacion->queHacer,
            'envios' => $envios->map(fn (Envio $envio): array => [
                ...$envio->only(['intento', 'resultado', 'codigo_sunat', 'mensaje']), 'enviado_en' => self::utc($envio->enviado_en),
            ])->all(),
            'resumen' => $resumen === null ? null : ['numero' => $resumen->numero(), 'estado' => $resumen->estado],
            'baja' => $baja === null ? null : [
                ...$baja->only(['estado', 'motivo', 'mensaje', 'codigo_sunat']), 'numero' => $baja->numero(), 'pedida_en' => self::utc($baja->creado_en),
                'pedida_por' => Persona::query()->whereKey($baja->solicitado_por)->value('nombre'),
            ],
            'modifica' => $original === null ? null : self::enlace($original),
            'reemplaza_a' => $comprobante->reemplaza_a === null ? null : self::enlace(Comprobante::query()->findOrFail($comprobante->reemplaza_a)),
            'notas' => $comprobante->notas()->orderBy('emitido_en')->get()->map(self::enlace(...))->all(),
            'tiene_xml' => Archivo::vigente($de, Archivo::XML) !== null,
            'tiene_constancia' => self::constanciaDe($comprobante) !== null,
            'qr' => self::qr($comprobante),
            'valor_resumen' => $comprobante->hash,
            'limite_de_envio' => $enResumen ? null : ConexionConSunat::plazos()->limiteDeEnvio($comprobante->fecha()),
            'puede' => self::puede($comprobante, $detenido),
        ];
    }

    /** @return array<string, mixed> */
    public static function porAtender(Comprobante $comprobante): array
    {
        $envios = Envio::query()->where('comprobante_id', $comprobante->id)->orderByDesc('intento')->get();
        $detenido = $comprobante->envio_detenido ?? self::resumenDe($comprobante)?->envio_detenido;
        $explicacion = ExplicacionDeEnvio::de($comprobante->estado, $comprobante->vaEnResumen(), self::envioEncendido(), $detenido, $envios->count());

        return [
            ...self::de($comprobante),
            'local' => Local::query()->whereKey($comprobante->local_id)->value('nombre'),
            'que_paso' => $explicacion->quePaso,
            'que_hacer' => $explicacion->queHacer,
            'mensaje' => $envios->first()?->mensaje,
        ];
    }

    public static function numero(Comprobante $comprobante): string
    {
        return $comprobante->serie.'-'.str_pad((string) $comprobante->correlativo, self::CIFRAS, '0', STR_PAD_LEFT);
    }

    public static function envioEncendido(): bool
    {
        return ConexionConSunat::ambiente() !== null && Credencial::query()->whereNull('retirada_en')->whereNull('clave_rechazada_en')->exists();
    }

    public static function constanciaDe(Comprobante $comprobante): ?Archivo
    {
        $propia = Archivo::vigente(['comprobante_id' => $comprobante->id], Archivo::CONSTANCIA);
        if ($propia !== null || ! $comprobante->vaEnResumen()) {
            return $propia;
        }
        $resumenId = ItemDeResumen::query()->where('comprobante_id', $comprobante->id)->where('condicion', ItemDeResumen::ADICIONAR)->max('resumen_id');

        return $resumenId === null ? null : Archivo::vigente(['resumen_id' => (int) $resumenId], Archivo::CONSTANCIA);
    }

    private static function resumenDe(Comprobante $comprobante): ?Resumen
    {
        return Resumen::query()->whereIn('id', ItemDeResumen::query()->select('resumen_id')->where('comprobante_id', $comprobante->id)->where('condicion', ItemDeResumen::ADICIONAR))
            ->orderByDesc('id')->first();
    }

    public static function admiteBaja(Comprobante $comprobante): bool
    {
        return $comprobante->estado->vale() && Baja::vigenteDe($comprobante->id) === null && $comprobante->notas()->doesntExist()
            && Calendario::hoy() <= ConexionConSunat::plazos()->limiteDeBaja($comprobante->fecha());
    }

    public static function admiteReenvio(Comprobante $comprobante, ?string $detenido): bool
    {
        return match ($comprobante->estado) {
            EstadoDelComprobante::Emitido, EstadoDelComprobante::Enviado => $detenido !== null
                && ! in_array($detenido, [RegistrarRespuesta::SIN_CERTEZA, RegistrarRespuesta::ORIGINAL_NO_VALE], true),
            EstadoDelComprobante::Rechazado => $comprobante->vaEnResumen(),
            default => false,
        };
    }

    /** @return array<string, bool> */
    private static function puede(Comprobante $comprobante, ?string $detenido): array
    {
        $libre = $comprobante->estado->vale() && Baja::vigenteDe($comprobante->id) === null;
        $sinDevolver = $comprobante->importe_total_cent - (int) $comprobante->notas()->sum('importe_total_cent');

        return [
            'nota' => $libre && ! $comprobante->esNota() && $sinDevolver > 0,
            'baja' => self::admiteBaja($comprobante),
            'factura' => $libre && $comprobante->tipo === Comprobante::BOLETA && $comprobante->venta_id !== null && $comprobante->notas()->doesntExist(),
            'reenvio' => self::admiteReenvio($comprobante, $detenido),
            'emitir_de_nuevo' => $comprobante->estado === EstadoDelComprobante::Rechazado && $comprobante->tipo === Comprobante::FACTURA && $comprobante->venta_id !== null,
        ];
    }

    /** @return array<string, mixed> */
    private static function enlace(Comprobante $comprobante): array
    {
        return [...$comprobante->only(['id', 'tipo', 'importe_total_cent']), 'numero' => self::numero($comprobante), 'estado' => $comprobante->estado->value, 'emitido_en' => self::utc($comprobante->emitido_en)];
    }

    /** @return array<string, mixed> */
    private static function emisor(Comprobante $comprobante): array
    {
        $empresa = Empresa::actual();
        $local = Local::query()->findOrFail($comprobante->local_id);

        return [...$empresa->only(['ruc', 'razon_social', 'nombre_comercial']), 'direccion' => $local->getAttribute('direccion')];
    }

    private static function qr(Comprobante $comprobante): string
    {
        return implode('|', [
            Empresa::actual()->ruc, $comprobante->tipo, $comprobante->serie, (string) $comprobante->correlativo,
            self::enSoles($comprobante->total_igv_cent), self::enSoles($comprobante->importe_total_cent), $comprobante->fecha(),
            $comprobante->cliente_tipo_doc ?? '', $comprobante->cliente_num_doc ?? '', $comprobante->hash ?? '',
        ]);
    }

    private static function enSoles(int $centimos): string
    {
        return intdiv($centimos, 100).'.'.str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function utc(string $momento): string
    {
        return Carbon::parse($momento)->toIso8601ZuluString();
    }
}

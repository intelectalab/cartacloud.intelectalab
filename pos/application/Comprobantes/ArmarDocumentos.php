<?php

namespace Pos\Application\Comprobantes;

use Core\Sunat\Documentos\ComunicacionDeBaja;
use Core\Sunat\Documentos\Documento;
use Core\Sunat\Documentos\DocumentoDeVenta;
use Core\Sunat\Documentos\Emisor;
use Core\Sunat\Documentos\Linea;
use Core\Sunat\Documentos\LineaDeBaja;
use Core\Sunat\Documentos\LineaDeResumen;
use Core\Sunat\Documentos\Modificacion;
use Core\Sunat\Documentos\Receptor;
use Core\Sunat\Documentos\ResumenDiario;
use Core\Sunat\Documentos\Totales;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\DocumentoFirmado;
use Core\Sunat\Firma\Firmador;
use Core\Sunat\Xml\ConstructorDeXml;
use Core\Sunat\Xml\Esquemas;
use DateTimeImmutable;
use LogicException;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Detalle;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Permisos\Local;

final readonly class ArmarDocumentos
{
    public function deVenta(Comprobante $comprobante): DocumentoDeVenta
    {
        $lineas = $comprobante->lineas()->reject(fn (Detalle $linea): bool => $linea->es_recargo_consumo)->map(fn (Detalle $linea): Linea => new Linea(
            $linea->descripcion, $linea->cantidad_mil, $linea->unidad, $linea->valor_venta_cent, $linea->igv_cent,
            $linea->tasa_bp, $linea->afectacion_igv, $linea->icbper_bolsas ?? 0,
        ))->values()->all();

        return new DocumentoDeVenta(
            self::emisor($comprobante->local_id), $comprobante->tipo, $comprobante->serie, $comprobante->correlativo, $comprobante->enLima(),
            self::receptor($comprobante), array_values($lineas), self::totales($comprobante), self::modificacion($comprobante),
        );
    }

    public function deResumen(Resumen $resumen): ResumenDiario
    {
        $condiciones = ItemDeResumen::query()->where('resumen_id', $resumen->id)->pluck('condicion', 'comprobante_id');
        $comprobantes = Comprobante::query()->whereIn('id', $condiciones->keys())->orderBy('emitido_en')->orderBy('tipo')->orderBy('correlativo')->get();

        return new ResumenDiario(
            self::emisor($resumen->local_id), new DateTimeImmutable($resumen->fecha_emision), new DateTimeImmutable($resumen->generado_el), $resumen->correlativo,
            array_values($comprobantes->map(fn (Comprobante $comprobante): LineaDeResumen => new LineaDeResumen(
                $comprobante->tipo, $comprobante->numero(), self::receptor($comprobante), self::totales($comprobante), $this->deVenta($comprobante)->tasaBp(),
                $condiciones->get($comprobante->id) === ItemDeResumen::ANULAR ? LineaDeResumen::ANULAR : LineaDeResumen::ADICIONAR,
                self::modificacion($comprobante),
            ))->all()),
        );
    }

    public function deBaja(Baja $baja): ComunicacionDeBaja
    {
        if ($baja->generada_el === null || $baja->correlativo === null) {
            throw new LogicException('La baja todavía no tiene número.');
        }
        $comprobante = Comprobante::query()->findOrFail($baja->comprobante_id);

        return new ComunicacionDeBaja(
            self::emisor($comprobante->local_id), new DateTimeImmutable($comprobante->fecha()), new DateTimeImmutable($baja->generada_el), $baja->correlativo,
            [new LineaDeBaja($comprobante->tipo, $comprobante->serie, $comprobante->correlativo, $baja->motivo)],
        );
    }

    public function firmar(Documento $documento, Certificado $certificado): DocumentoFirmado
    {
        $firmado = new Firmador()->firmar(new ConstructorDeXml(ConexionConSunat::parametros())->construir($documento), $documento->archivo(), $certificado);
        Esquemas::exigir($firmado->xml);

        return $firmado;
    }

    private static function emisor(int $localId): Emisor
    {
        $empresa = Empresa::actual();
        $local = Local::query()->findOrFail($localId);
        $ubigeo = $local->getAttribute('ubigeo');

        return new Emisor(
            $empresa->ruc, $empresa->razon_social, $empresa->nombre_comercial, (string) $local->getAttribute('direccion'),
            is_string($ubigeo) ? $ubigeo : null, (string) $local->getAttribute('codigo_sunat'),
        );
    }

    private static function receptor(Comprobante $comprobante): ?Receptor
    {
        return $comprobante->cliente_tipo_doc === null || $comprobante->cliente_num_doc === null ? null : new Receptor(
            $comprobante->cliente_tipo_doc, $comprobante->cliente_num_doc, $comprobante->cliente_nombre ?? '', $comprobante->cliente_direccion,
        );
    }

    private static function modificacion(Comprobante $comprobante): ?Modificacion
    {
        $original = $comprobante->original();

        return $original === null ? null : new Modificacion($original->tipo, $original->numero(), (string) $comprobante->motivo_codigo, (string) $comprobante->motivo_nota);
    }

    private static function totales(Comprobante $comprobante): Totales
    {
        return new Totales(
            $comprobante->total_gravado_cent, $comprobante->total_exonerado_cent, $comprobante->total_inafecto_cent, $comprobante->total_igv_cent,
            $comprobante->total_icbper_cent, $comprobante->total_recargo_cent, $comprobante->importe_total_cent,
        );
    }
}

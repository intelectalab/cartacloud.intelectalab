import type { Comprobante, Empresa, Linea, Local } from '../datos/tipos';
import { montoEnLetras } from './letras';
import { eleccionEnTexto } from './combos';
import type { Totales } from './totales';

export interface Lugar {
  empresa: Empresa;
  local: Local;
}

const LARGO_DE_CUENTA = 20;
const LARGO_DE_TEXTO = 60;

const encabezadoDe = ({ empresa, local }: Lugar): string[] => [
  empresa.nombreComercial ?? empresa.razonSocial,
  ...(empresa.nombreComercial === null ? [] : [empresa.razonSocial]),
  `RUC ${empresa.ruc}`,
  local.direccion,
];

const importe = (texto: string, importeCent: number) => ({ texto, importe_cent: importeCent });
const siHay = (texto: string, importeCent: number) =>
  importeCent === 0 ? [] : [importe(texto, importeCent)];

const detalleDe = (linea: Linea): string[] =>
  [...eleccionEnTexto(linea), linea.nota, linea.cortesia === null ? '' : 'Cortesía'].filter(
    (texto) => texto !== '',
  );

export function precuentaImpresa(
  lugar: Lugar,
  { lineas, descuentoCent, consumoCent, promociones }: Totales,
  {
    nombre,
    atendio,
    hora,
    recargoCent,
  }: { nombre: string; atendio: string; hora: string; recargoCent: number },
) {
  const promocionesCent = promociones.reduce((suma, una) => suma + una.descuentoCent, 0);
  return {
    encabezado: encabezadoDe(lugar),
    cuenta: nombre.slice(0, LARGO_DE_CUENTA),
    atendio,
    hora,
    lineas: lineas.map(({ linea, importeCent }) => ({
      cantidad_mil: linea.cantidadMil,
      texto: linea.nombre,
      detalle: detalleDe(linea),
      importe_cent: importeCent,
    })),
    subtotales: [
      ...promociones.map((una) => importe(una.nombre.slice(0, LARGO_DE_TEXTO), -una.descuentoCent)),
      ...siHay('Descuento', promocionesCent - descuentoCent),
      ...siHay(lugar.local.recargoTexto ?? 'Recargo al consumo', recargoCent),
    ],
    total_cent: consumoCent + recargoCent,
    pie: [],
  };
}

export function comprobanteImpreso(
  lugar: Lugar,
  comprobante: Comprobante,
  pagos: readonly { nombre: string; montoCent: number }[],
) {
  const { cliente } = comprobante;
  return {
    encabezado: encabezadoDe(lugar),
    tipo: comprobante.tipo,
    serie: comprobante.serie,
    correlativo: comprobante.correlativo,
    emitido_en: comprobante.emitidoEn,
    cliente:
      cliente === null
        ? null
        : {
            documento: `${cliente.tipoDoc === '6' ? 'RUC' : 'DNI'} ${cliente.numDoc}`,
            nombre: cliente.nombre === '' ? '-' : cliente.nombre,
            direccion: null,
          },
    lineas: comprobante.lineas.map(({ cantidadMil, descripcion, totalCent }) => ({
      cantidad_mil: cantidadMil,
      texto: descripcion,
      detalle: [],
      importe_cent: totalCent,
    })),
    subtotales: [
      ...siHay('Op. gravada', comprobante.totalGravadoCent),
      ...siHay('Op. exonerada', comprobante.totalExoneradoCent),
      ...siHay('Op. inafecta', comprobante.totalInafectoCent),
      ...siHay('IGV', comprobante.totalIgvCent),
      ...siHay('ICBPER', comprobante.totalIcbperCent),
      ...siHay(lugar.local.recargoTexto ?? 'Recargo al consumo', comprobante.totalRecargoCent),
    ],
    total_cent: comprobante.importeTotalCent,
    en_letras: montoEnLetras(comprobante.importeTotalCent),
    pagos: pagos.map(({ nombre, montoCent }) => importe(nombre, montoCent)),
    qr: null,
    valor_resumen: null,
    pie: [
      `Representación impresa de la ${comprobante.tipo === '01' ? 'factura' : 'boleta de venta'} electrónica`,
    ],
  };
}

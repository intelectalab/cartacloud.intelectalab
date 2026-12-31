import { sumar } from '@cartacloud/dominio-ts';
import { enTransaccion, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Cuenta } from '../datos/tipos';
import { numerar } from './cobro';
import {
  aperturaDe,
  encolar,
  exigirPermiso,
  horaDe,
  revisarReloj,
  turnoAbierto,
  usarAutorizacion,
  type Puesto,
} from './puesto';

export const efectivoDe = ({ pagos }: Pick<Cuenta, 'pagos'>): number =>
  sumar(...pagos.filter(({ forma }) => forma === 'efectivo').map(({ montoCent }) => montoCent));

const ANULACION_DE_LA_OPERACION = '01';
const NOTA_DE_CREDITO = '07';
const LARGO_DEL_MOTIVO = 100;

async function emitirNotas(
  escritura: Escritura,
  puesto: Puesto,
  usuarioId: number,
  {
    cuentaId,
    motivo,
    autorizacionId,
    dependeDe,
  }: { cuentaId: string; motivo: string; autorizacionId: string; dependeDe: string[] },
): Promise<void> {
  const subidas = await escritura.objectStore('cola').getAll();
  const series = await escritura.objectStore('series').getAll();
  const comprobantes = escritura.objectStore('comprobantes').index('cuenta');
  for (const comprobante of await comprobantes.getAll(cuentaId)) {
    const puede = series.some(
      ({ tipo, estado, modificaTipo }) =>
        tipo === NOTA_DE_CREDITO && estado === 'activa' && modificaTipo === comprobante.tipo,
    );
    if (!puede) continue;
    await revisarReloj(escritura, puesto);
    const numero = await numerar(escritura, NOTA_DE_CREDITO, puesto.ahora(), comprobante.tipo);
    const emision = subidas.find(
      ({ tipo, datos }) =>
        tipo === 'comprobante.emitir' && datos['comprobanteId'] === comprobante.id,
    );
    await encolar(escritura, puesto, {
      tipo: 'nota_credito.emitir',
      usuarioId,
      dependeDe: [...dependeDe, ...(emision ? [emision.operacionUuid] : [])],
      datos: {
        notaId: crypto.randomUUID(),
        comprobanteId: comprobante.id,
        ...numero,
        emitidoEn: horaDe(puesto),
        motivoCodigo: ANULACION_DE_LA_OPERACION,
        motivo: motivo.slice(0, LARGO_DEL_MOTIVO),
        importeTotalCent: comprobante.importeTotalCent,
        autorizacionId,
      },
    });
  }
}

export const anularVenta = (
  puesto: Puesto,
  usuarioId: number,
  {
    cuentaId,
    motivo,
    autorizacion,
  }: { cuentaId: string; motivo: string; autorizacion: Autorizacion },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'venta.cobrar');
    const turno = await turnoAbierto(escritura);
    const cuenta = await escritura.objectStore('cuentas').get(cuentaId);
    if (cuenta?.estado !== 'cobrada') throw new ErrorDelPos('venta_no_disponible');
    if (motivo.trim() === '') throw new ErrorDelPos('motivo_faltante');
    const permiso = await usarAutorizacion(escritura, puesto, autorizacion, {
      capacidad: 'comprobante.anular',
      objetoId: cuentaId,
    });
    const anuladaEn = horaDe(puesto);
    const montoCent = efectivoDe(cuenta);
    const devuelve = cuenta.turnoId !== turno.id && montoCent > 0;
    const devolucionId = devuelve ? crypto.randomUUID() : null;
    if (devolucionId !== null) {
      await escritura.objectStore('movimientos').add({
        id: devolucionId,
        turnoId: turno.id,
        tipo: 'egreso',
        montoCent,
        causa: motivo.trim(),
        usuarioId,
        ocurridoEn: anuladaEn,
      });
    }
    const anulada: Cuenta = {
      ...cuenta,
      estado: 'anulada',
      anulacion: {
        motivo: motivo.trim(),
        anuladaEn,
        anuladaPor: usuarioId,
        turnoId: turno.id,
        autorizacionId: autorizacion.id,
      },
    };
    await escritura.objectStore('cuentas').put(anulada);
    const anulacion = await encolar(escritura, puesto, {
      tipo: 'venta.anular',
      usuarioId,
      dependeDe: [
        ...aperturaDe(turno),
        ...(cuenta.operacionUuid === null ? [] : [cuenta.operacionUuid]),
        ...(permiso === null ? [] : [permiso]),
      ],
      datos: {
        ventaId: cuentaId,
        turnoId: turno.id,
        motivo: motivo.trim(),
        anuladoEn: anuladaEn,
        autorizacionId: autorizacion.id,
        devolucionId,
      },
    });
    await emitirNotas(escritura, puesto, usuarioId, {
      cuentaId,
      motivo: motivo.trim(),
      autorizacionId: autorizacion.id,
      dependeDe: [anulacion],
    });
    return anulada;
  });

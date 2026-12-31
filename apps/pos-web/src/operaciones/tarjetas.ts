import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { TarjetaConsultada } from '../datos/tipos';
import type { PagoPedido } from '../dominio/caja';
import { fechaEn } from '../dominio/fechas';
import { claveDelEquipo as resumir } from '../nodo/cliente';
import { FallaDelServidor, type Servidor, type TarjetaVendida } from '../sincronizacion/api';
import { exigirPermiso, leerEquipo, leerLugar, turnoAbierto, type Puesto } from './puesto';
import { moverCaja } from './turno';

const UN_DIA = 86_400_000;
const TERMINACION = 4;

export const codigoDeTarjeta = (escrito: string): string =>
  escrito.replace(/[^0-9a-z]/gi, '').toUpperCase();

const vigente = ({ consultadaEn }: TarjetaConsultada, ahora: number): boolean =>
  ahora >= consultadaEn && ahora - consultadaEn < UN_DIA;

const guardadas = async (escritura: Escritura, ahora: number): Promise<TarjetaConsultada[]> =>
  ((await leerAjuste(escritura, 'tarjetas')) ?? []).filter((una) => vigente(una, ahora));

export interface SaldoDeTarjeta {
  codigo: string;
  saldoCent: number;
  sinRed: boolean;
}

export async function consultarTarjeta(
  puesto: Puesto,
  servidor: Servidor,
  usuarioId: number,
  escrito: string,
): Promise<SaldoDeTarjeta> {
  const codigo = codigoDeTarjeta(escrito);
  const huella = await resumir(codigo);
  const equipo = await leerEquipo(puesto.base);
  const ahora = puesto.ahora();
  try {
    const { saldoCent, venceEn, estado } = await servidor.consultarTarjeta(
      equipo,
      usuarioId,
      codigo,
    );
    if (estado !== 'vigente' || saldoCent <= 0) throw new ErrorDelPos('tarjeta_no_disponible');
    await enTransaccion(puesto.base, async (escritura) => {
      const otras = (await guardadas(escritura, ahora)).filter((una) => una.huella !== huella);
      await guardarAjuste(escritura, 'tarjetas', [
        ...otras,
        { huella, saldoCent, venceEn, consultadaEn: ahora },
      ]);
    });
    return { codigo, saldoCent, sinRed: false };
  } catch (motivo) {
    if (!(motivo instanceof FallaDelServidor) || motivo.tipo !== 'sin_red') throw motivo;
  }
  return enTransaccion(puesto.base, async (escritura) => {
    const { empresa } = await leerLugar(escritura);
    const guardada = (await guardadas(escritura, ahora)).find((una) => una.huella === huella);
    if (guardada === undefined) throw new ErrorDelPos('tarjeta_sin_consulta');
    const vencida =
      guardada.venceEn !== null && guardada.venceEn < fechaEn(new Date(ahora), empresa.zonaHoraria);
    if (vencida || guardada.saldoCent <= 0) throw new ErrorDelPos('tarjeta_no_disponible');
    return { codigo, saldoCent: guardada.saldoCent, sinRed: true };
  });
}

export async function gastarTarjetas(
  escritura: Escritura,
  puesto: Puesto,
  pagos: readonly PagoPedido[],
  huellas: ReadonlyMap<string, string>,
): Promise<void> {
  if (huellas.size === 0) return;
  const tarjetas = await guardadas(escritura, puesto.ahora());
  for (const { tarjeta, montoCent } of pagos) {
    if (!tarjeta) continue;
    const guardada = tarjetas.find(({ huella }) => huella === huellas.get(tarjeta.codigo));
    if (guardada === undefined) throw new ErrorDelPos('tarjeta_sin_consulta');
    if (guardada.saldoCent < montoCent) throw new ErrorDelPos('tarjeta_sin_saldo');
    guardada.saldoCent -= montoCent;
  }
  await guardarAjuste(escritura, 'tarjetas', tarjetas);
}

export async function huellasDe(pagos: readonly PagoPedido[]): Promise<Map<string, string>> {
  const huellas = new Map<string, string>();
  for (const { tarjeta } of pagos) {
    if (tarjeta) huellas.set(tarjeta.codigo, await resumir(tarjeta.codigo));
  }
  return huellas;
}

export async function venderTarjeta(
  puesto: Puesto,
  servidor: Servidor,
  usuarioId: number,
  { montoCent, clave }: { montoCent: number; clave: string },
): Promise<TarjetaVendida> {
  await enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'caja.movimiento');
    await turnoAbierto(escritura);
  });
  const equipo = await leerEquipo(puesto.base);
  const vendida = await servidor
    .venderTarjeta(equipo, usuarioId, { montoCent, clave })
    .catch((motivo: unknown) => {
      if (motivo instanceof FallaDelServidor && motivo.tipo === 'sin_red') {
        throw new ErrorDelPos('necesita_internet');
      }
      throw motivo;
    });
  await moverCaja(puesto, usuarioId, {
    tipo: 'ingreso',
    montoCent,
    causa: `Tarjeta de regalo ${vendida.codigo.slice(-TERMINACION)}`,
  });
  return vendida;
}

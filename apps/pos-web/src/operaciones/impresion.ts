import { enTransaccion } from '../datos/base';
import type { Autorizacion, Comprobante, Cuenta } from '../datos/tipos';
import { comprobanteImpreso, precuentaImpresa, type Lugar } from '../dominio/documentos-impresos';
import type { Totales } from '../dominio/totales';
import { nodoDe, pedirLaCuenta } from './cuentas';
import { anotar, exigirPermiso, horaDe, leerLugar, usarAutorizacion, type Puesto } from './puesto';

const lugarDe = (puesto: Puesto): Promise<Lugar> => enTransaccion(puesto.base, leerLugar);

const registrar = (
  puesto: Puesto,
  usuarioId: number,
  accion: string,
  detalle: Record<string, unknown>,
): Promise<string> =>
  enTransaccion(puesto.base, (escritura) => anotar(escritura, puesto, usuarioId, accion, detalle));

export async function imprimirPrecuenta(
  puesto: Puesto,
  usuarioId: number,
  {
    cuenta,
    totales,
    nombre,
    atendio,
    recargoCent,
  }: { cuenta: Cuenta; totales: Totales; nombre: string; atendio: string; recargoCent: number },
): Promise<true> {
  await enTransaccion(puesto.base, (escritura) =>
    exigirPermiso(escritura, usuarioId, 'precuenta.imprimir'),
  );
  const nodo = nodoDe(puesto);
  const hora = horaDe(puesto);
  if (cuenta.porCobrarDesde === null && cuenta.mesaId !== null) {
    await pedirLaCuenta(puesto, usuarioId, cuenta.id);
  }
  await registrar(puesto, usuarioId, 'pos.imprimir_precuenta', { ventaId: cuenta.id });
  await nodo.imprimir(usuarioId, {
    tipo: 'precuenta',
    ventaId: cuenta.id,
    documento: precuentaImpresa(await lugarDe(puesto), totales, {
      nombre,
      atendio,
      hora,
      recargoCent,
    }),
  });
  return true;
}

export async function imprimirComprobantes(
  puesto: Puesto,
  usuarioId: number,
  {
    cuenta,
    comprobantes,
    formas,
    otraVez,
  }: {
    cuenta: Cuenta;
    comprobantes: readonly Comprobante[];
    formas: (forma: Cuenta['pagos'][number]['forma']) => string;
    otraVez: boolean;
  },
): Promise<true> {
  const nodo = nodoDe(puesto);
  const lugar = await lugarDe(puesto);
  const conEfectivo = cuenta.pagos.some(({ forma }) => forma === 'efectivo');
  for (const [i, comprobante] of comprobantes.entries()) {
    if (otraVez) {
      await registrar(puesto, usuarioId, 'pos.reimprimir', {
        ventaId: cuenta.id,
        comprobanteId: comprobante.id,
      });
    }
    const pagos =
      comprobantes.length > 1
        ? []
        : cuenta.pagos
            .filter(({ esPropina }) => !esPropina)
            .map(({ forma, montoCent }) => ({ nombre: formas(forma), montoCent }));
    await nodo.imprimir(usuarioId, {
      tipo: 'comprobante',
      ventaId: cuenta.id,
      abrirCajon: !otraVez && conEfectivo && i === 0,
      documento: comprobanteImpreso(lugar, comprobante, pagos),
    });
  }
  return true;
}

export async function abrirCajon(
  puesto: Puesto,
  usuarioId: number,
  { dispositivoId, autorizacion }: { dispositivoId: string; autorizacion?: Autorizacion },
): Promise<true> {
  const nodo = nodoDe(puesto);
  await enTransaccion(puesto.base, async (escritura) => {
    if (autorizacion) {
      await usarAutorizacion(escritura, puesto, autorizacion, {
        capacidad: 'cajon.abrir_sin_venta',
        objetoId: dispositivoId,
      });
    } else await exigirPermiso(escritura, usuarioId, 'cajon.abrir_sin_venta');
    await anotar(escritura, puesto, usuarioId, 'pos.abrir_cajon', {
      autorizacionId: autorizacion?.id ?? null,
    });
  });
  await nodo.imprimir(usuarioId, {
    tipo: 'abrir_cajon',
    ...(autorizacion ? { autorizacionId: autorizacion.id } : {}),
  });
  return true;
}

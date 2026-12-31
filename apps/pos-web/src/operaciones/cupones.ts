import { enTransaccion } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Cuenta } from '../datos/tipos';
import { FallaDelServidor, type Servidor } from '../sincronizacion/api';
import { cambiarCupones } from './cuentas';
import { leerEquipo, leerTodos, type Puesto } from './puesto';

const normal = (codigo: string): string => codigo.trim().toUpperCase();

export async function ponerCupon(
  puesto: Puesto,
  servidor: Servidor,
  usuarioId: number,
  { cuentaId, codigo }: { cuentaId: string; codigo: string },
): Promise<Cuenta> {
  const cupon = await enTransaccion(puesto.base, async (escritura) => {
    const encontrado = (await leerTodos(escritura, 'cupon')).find(
      (uno) => normal(uno.codigo) === normal(codigo),
    );
    const promocion = (await leerTodos(escritura, 'promocion')).find(
      ({ id }) => id === encontrado?.promocionId,
    );
    if (
      encontrado === undefined ||
      promocion === undefined ||
      encontrado.disponibles === 0 ||
      promocion.disponibles === 0
    ) {
      throw new ErrorDelPos('cupon_no_sirve');
    }
    if (promocion.usosPorCliente !== null) throw new ErrorDelPos('cupon_pide_cliente');
    return encontrado;
  });
  const equipo = await leerEquipo(puesto.base);
  try {
    const { disponible, mensaje } = await servidor.comprobarCupon(equipo, usuarioId, cupon.codigo);
    if (!disponible) {
      throw new FallaDelServidor('falla', 'Ese cupón no se puede usar', mensaje ?? '');
    }
  } catch (motivo) {
    if (!(motivo instanceof FallaDelServidor) || motivo.tipo !== 'sin_red') throw motivo;
  }
  return cambiarCupones(puesto, usuarioId, cuentaId, (cupones) => [
    ...cupones.filter(({ promocionId }) => promocionId !== cupon.promocionId),
    { cuponId: cupon.id, promocionId: cupon.promocionId, codigo: cupon.codigo },
  ]);
}

export const quitarCupon = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, cuponId }: { cuentaId: string; cuponId: number },
): Promise<Cuenta> =>
  cambiarCupones(puesto, usuarioId, cuentaId, (cupones) =>
    cupones.filter((uno) => uno.cuponId !== cuponId),
  );

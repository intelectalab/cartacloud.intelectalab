import { enTransaccion, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import { encolar, exigirPermiso, horaDe, leerUno, type Puesto } from './puesto';

export interface CambioDeAgotado {
  productoId: number;
  agotado: boolean;
}

export async function anotarAgotado(
  escritura: Escritura,
  { productoId, agotado }: CambioDeAgotado,
): Promise<boolean> {
  const almacen = escritura.objectStore('maestros');
  const filas = (await almacen.index('entidad').getAll('agotado')).filter(
    ({ datos }) => 'productoId' in datos && datos.productoId === productoId,
  );
  if (filas.length > 0 === agotado) return false;
  for (const { clave } of filas) await almacen.delete(['agotado', clave]);
  if (agotado) {
    await almacen.put({
      entidad: 'agotado',
      clave: `local-${String(productoId)}`,
      datos: { id: 0, productoId },
    });
  }
  return true;
}

export const cambiarAgotado = (
  puesto: Puesto,
  usuarioId: number,
  cambio: CambioDeAgotado,
): Promise<boolean> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'agotado.marcar');
    if ((await leerUno(escritura, 'producto', cambio.productoId)) === undefined) {
      throw new ErrorDelPos('producto_no_disponible');
    }
    if (!(await anotarAgotado(escritura, cambio))) return false;
    await encolar(escritura, puesto, {
      tipo: 'agotado.cambiar',
      usuarioId,
      datos: { ...cambio, ocurridoEn: horaDe(puesto) },
    });
    return true;
  });

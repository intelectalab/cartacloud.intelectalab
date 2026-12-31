import { enTransaccion, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { TipoDeMarca, UltimaMarca } from '../datos/tipos';
import { encolar, horaDe, leerUno, revisarReloj, type Puesto } from './puesto';
import { comprobar } from './sesion';

const MISMA_MARCA_MS = 60_000;

export const anotarUltimaMarca = async (
  escritura: Escritura,
  marca: UltimaMarca,
): Promise<void> => {
  await escritura
    .objectStore('maestros')
    .put({ entidad: 'ultima_marca', clave: String(marca.id), datos: marca });
};

export async function marcar(
  puesto: Puesto,
  { usuarioId, pin, tipo }: { usuarioId: number; pin: string; tipo: TipoDeMarca },
): Promise<UltimaMarca> {
  await comprobar(puesto, usuarioId, pin, () => true);
  return enTransaccion(puesto.base, async (escritura) => {
    await revisarReloj(escritura, puesto);
    const previa = await leerUno(escritura, 'ultima_marca', usuarioId);
    if (
      previa?.tipo === tipo &&
      Math.abs(puesto.ahora() - Date.parse(previa.ocurridoEn)) < MISMA_MARCA_MS
    ) {
      throw new ErrorDelPos('ya_marcada');
    }
    const marca: UltimaMarca = { id: usuarioId, tipo, ocurridoEn: horaDe(puesto) };
    await anotarUltimaMarca(escritura, marca);
    await encolar(escritura, puesto, {
      tipo: 'marcacion.registrar',
      usuarioId,
      datos: { marcacionId: crypto.randomUUID(), tipo, ocurridoEn: marca.ocurridoEn },
    });
    return marca;
  });
}

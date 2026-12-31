import { enTransaccion, guardarAjuste } from '../datos/base';
import type { Equipo } from '../datos/tipos';
import type { Puesto } from '../operaciones/puesto';
import type { Servidor } from './api';

export async function registrarEquipo(
  puesto: Puesto,
  servidor: Servidor,
  { codigo, nombre }: { codigo: string; nombre: string },
): Promise<Equipo> {
  const { equipo, horaServidor } = await servidor.registrar(codigo.trim(), nombre.trim());
  await enTransaccion(puesto.base, async (escritura) => {
    await guardarAjuste(escritura, 'equipo', equipo);
    await guardarAjuste(escritura, 'reloj', {
      desfaseMs: puesto.ahora() - horaServidor,
      horaVista: puesto.ahora(),
    });
  });
  return equipo;
}

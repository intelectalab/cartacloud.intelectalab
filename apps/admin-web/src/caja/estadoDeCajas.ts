import { usePeticion, type Consulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import type { EstadoDeCaja } from './tipos';

export function useEstadoDeCajas(local: string | null): Consulta<EstadoDeCaja[]> {
  return usePeticion('estadoDeCajas', JSON.stringify(local), async (cliente, senal) => {
    const { datos } = await cliente.leer<{ datos: EstadoDeCaja[] }>(
      RUTAS.estadoDeCajas.ruta,
      { local_id: local },
      senal,
    );
    return datos;
  });
}

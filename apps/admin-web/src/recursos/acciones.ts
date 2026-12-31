import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import type { Accion } from '../componentes/tabla/Tabla';
import { estaArchivado, nombreDe, palabrasDe, type Fila, type Recurso } from './recursos';

export function useReactivar(recurso: Recurso, alTerminar: () => void) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const reactivar = async (fila: Fila) => {
    const ruta = `${RUTAS[recurso.rutaDeBaja ?? recurso.ruta].ruta}/${encodeURIComponent(fila.id)}/alta`;
    const hecho = await enviar('crear', ruta, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', `${nombreDe(recurso, fila)} está de vuelta.`);
    alTerminar();
  };
  return { enviando, reactivar };
}

export function accionesDeRecurso(
  recurso: Recurso,
  fila: Fila,
  abrir: (tipo: 'editar' | 'archivar') => void,
  { enviando, reactivar }: ReturnType<typeof useReactivar>,
  propia = false,
): Accion[] {
  const archivado = estaArchivado(recurso, fila);
  const motivo = archivado ? `Ya está ${palabrasDe(recurso).hecho}` : null;
  const editar: Accion = {
    tipo: 'editar',
    motivo,
    alUsar: () => {
      abrir('editar');
    },
  };
  if (recurso.activo === undefined && recurso.sinBaja) return [editar];
  if (archivado && recurso.reactivable) {
    return [
      editar,
      {
        tipo: 'reactivar',
        motivo: enviando ? 'Reactivando' : null,
        alUsar: () => {
          void reactivar(fila);
        },
      },
    ];
  }
  const deFabrica = fila['de_fabrica'] === true ? 'Un rol de fábrica no se archiva' : null;
  const esPropia = propia ? 'No puedes cambiar tu propio acceso' : null;
  return [
    editar,
    {
      tipo: recurso.baja ? 'desactivar' : 'archivar',
      motivo: motivo ?? deFabrica ?? esPropia,
      alUsar: () => {
        abrir('archivar');
      },
    },
  ];
}

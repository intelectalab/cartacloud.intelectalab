import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { nombreDe, palabrasDe, type Fila, type Recurso } from './recursos';

export function ArchivarRecurso({
  recurso,
  fila,
  alCerrar,
  alArchivar,
}: {
  recurso: Recurso;
  fila: Fila;
  alCerrar: () => void;
  alArchivar: () => void;
}) {
  const avisar = useAvisar();
  const nombre = nombreDe(recurso, fila);
  const { baja, hecho, efecto } = palabrasDe(recurso);
  return (
    <ConfirmarConMotivo
      titulo={`${baja} ${nombre}`}
      aceptar={baja}
      ruta={`${RUTAS[recurso.rutaDeBaja ?? recurso.ruta].ruta}/${encodeURIComponent(fila.id)}/baja`}
      alCerrar={alCerrar}
      alTerminar={() => {
        avisar('bien', `${nombre} quedó ${hecho}.`);
        alArchivar();
      }}
    >
      {efecto}
    </ConfirmarConMotivo>
  );
}

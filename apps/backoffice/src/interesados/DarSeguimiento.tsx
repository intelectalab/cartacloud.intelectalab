import { RUTAS } from '@panel/api/rutas';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { camposDeSeguimiento, type Interesado } from './interesado';

export function DarSeguimiento({
  a,
  alCerrar,
  alTerminar,
}: {
  a: Interesado;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  return (
    <FormularioCorto
      titulo={`Seguimiento de ${a.nombre}`}
      campos={camposDeSeguimiento}
      inicial={{
        estado: a.estado,
        motivo_perdida: a.motivo_perdida,
        proximo_contacto: a.proximo_contacto,
      }}
      metodo="modificar"
      ruta={`${RUTAS.prospectos.ruta}/${String(a.id)}`}
      hecho="Seguimiento guardado"
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    />
  );
}

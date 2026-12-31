import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { CopiarLocal } from '../cadena/CopiarLocal';
import { SegunConsulta } from '../componentes/Estados';
import { Detalle } from '../componentes/Detalle';
import { comoTexto, type DefinicionDeCampo } from '../formulario/campos';
import { AccionesDeRecurso } from './AccionesDeRecurso';
import {
  palabrasDe,
  estaArchivado,
  nombreDe,
  RECURSOS,
  textoDe,
  type Fila,
  type NombreDeRecurso,
} from './recursos';

function valorDeCampo(campo: DefinicionDeCampo, fila: Fila): string {
  const valor = fila[campo.clave];
  if (campo.tipo === 'interruptor') return valor === true ? 'Sí' : 'No';
  if (campo.tipo === 'lista') {
    return campo.opciones.find((opcion) => opcion.valor === comoTexto(valor))?.nombre ?? 'Sin dato';
  }
  return comoTexto(valor) || 'Sin dato';
}

export function DetalleDeRecurso({ recurso: nombre }: { recurso: NombreDeRecurso }) {
  const { id = '' } = useParams();
  const recurso = RECURSOS[nombre];
  const consulta = useConsulta<Fila>(recurso.ruta, {}, id);

  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(fila) => {
        const enColumnas = new Set(recurso.columnas.map(({ clave }) => clave));
        const datos = [
          ...recurso.columnas
            .filter(({ clave }) => clave !== recurso.titulo)
            .map((columna) => ({ nombre: columna.titulo, valor: textoDe(columna, fila) })),
          ...recurso.campos
            .filter(({ clave, tipo }) => !enColumnas.has(clave) && tipo !== 'relacion')
            .map((campo) => ({ nombre: campo.etiqueta, valor: valorDeCampo(campo, fila) })),
        ];
        return (
          <Detalle
            titulo={nombreDe(recurso, fila)}
            estado={estaArchivado(recurso, fila) ? palabrasDe(recurso).hecho : undefined}
            datos={datos}
            acciones={
              <>
                {nombre === 'locales' && !estaArchivado(recurso, fila) && (
                  <CopiarLocal id={fila.id} nombre={nombreDe(recurso, fila)} />
                )}
                <AccionesDeRecurso
                  recurso={nombre}
                  fila={fila}
                  alCambiar={() => {
                    if (consulta.tipo === 'lista') consulta.recargar();
                  }}
                />
              </>
            }
          />
        );
      }}
    </SegunConsulta>
  );
}

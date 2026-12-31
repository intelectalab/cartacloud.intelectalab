import { CircleDot, Plus } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { FormularioDeRecurso } from '../recursos/FormularioDeRecurso';
import { cuantasSeEligen } from '../recursos/recursos';
import { clases } from '../util/clases';
import { soles } from '../util/formato';
import { InsumosDeLaOpcion } from './InsumosDeLaOpcion';
import type { Grupo } from './tipos';

function Ficha({ grupo, recargar }: { grupo: Grupo; recargar: () => void }) {
  const { capacidadesDeEmpresa } = useSesion();
  const [creando, setCreando] = useState(false);
  return (
    <>
      <Detalle
        titulo={grupo.nombre}
        estado={grupo.activo ? undefined : 'archivado'}
        datos={[{ nombre: 'Se elige', valor: cuantasSeEligen(grupo) }]}
        acciones={
          <AccionesDeRecurso recurso="gruposDeOpciones" fila={grupo} alCambiar={recargar} />
        }
      />
      <Tarjeta
        titulo="Opciones"
        explica="El precio adicional se suma al del plato."
        accion={
          <Boton
            icono={Plus}
            motivo={grupo.activo ? null : 'Primero reactiva el grupo'}
            onClick={() => {
              setCreando(true);
            }}
          >
            Nueva opción
          </Boton>
        }
      >
        <ul className="renglones">
          {grupo.modificadores.map((opcion) => (
            <li key={opcion.id} className={clases(!opcion.activo && 'renglon-apagado')}>
              <span className="renglon-icono">
                <CircleDot size={19} aria-hidden />
              </span>
              <span className="recortado">
                {opcion.nombre}
                {!opcion.activo && <small>Archivada</small>}
              </span>
              <strong className="renglon-valor">
                {opcion.precio_cent === 0 ? 'Sin costo' : `+ ${soles(opcion.precio_cent)}`}
              </strong>
              {capacidadesDeEmpresa.has('receta.editar') && <InsumosDeLaOpcion opcion={opcion} />}
              <AccionesDeRecurso soloIconos recurso="opciones" fila={opcion} alCambiar={recargar} />
            </li>
          ))}
        </ul>
      </Tarjeta>
      {creando && (
        <FormularioDeRecurso
          recurso="opciones"
          rutaDeCreacion={`${RUTAS.gruposDeOpciones.ruta}/${String(grupo.id)}/modificadores`}
          alCerrar={() => {
            setCreando(false);
          }}
          alGuardar={() => {
            setCreando(false);
            recargar();
          }}
        />
      )}
    </>
  );
}

export function DetalleDeGrupo() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Grupo>('gruposDeOpciones', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus opciones aparecerán aquí">
      {(grupo) => (
        <Ficha
          grupo={grupo}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

import { BookCopy, ListChecks, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Link, Navigate, useNavigate, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Receta } from '../insumos/Receta';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { FormularioDeRecurso } from '../recursos/FormularioDeRecurso';
import { cuantasSeEligen, RECURSOS, textoDe } from '../recursos/recursos';
import { useNombres } from '../recursos/useTodo';
import { Disponibilidad } from './Disponibilidad';
import { ElegirGrupos } from './ElegirGrupos';
import { PreciosDelPlato } from './PreciosDelPlato';
import type { Plato } from './tipos';

function OpcionesDelPlato({ plato, recargar }: { plato: Plato; recargar: () => void }) {
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState(false);
  return (
    <Tarjeta
      titulo="Opciones"
      explica="Lo que se pregunta al pedirlo: término, acompañamiento o extras."
      accion={
        <Boton
          icono={Pencil}
          motivo={plato.activo ? null : 'Primero reactiva el plato'}
          onClick={() => {
            setAbierto(true);
          }}
        >
          Elegir grupos
        </Boton>
      }
    >
      {plato.grupos.length === 0 ? (
        <Vacio icono={ListChecks} titulo="Se pide sin opciones" />
      ) : (
        <ul className="renglones">
          {plato.grupos.map((grupo) => (
            <li key={grupo.id}>
              <span className="renglon-icono">
                <ListChecks size={19} aria-hidden />
              </span>
              <span>
                <Link to={conFiltros(`/carta/opciones/${String(grupo.id)}`)}>{grupo.nombre}</Link>
                <small>Se elige: {cuantasSeEligen({ ...grupo }).toLowerCase()}</small>
              </span>
            </li>
          ))}
        </ul>
      )}
      {abierto && (
        <ElegirGrupos
          plato={plato}
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

function VariantesDelPlato({ plato }: { plato: Plato }) {
  const conFiltros = useConFiltros();
  const navegar = useNavigate();
  const [creando, setCreando] = useState(false);
  const { variante_de_id: _principal, id, nombre: _nombre, ...comunes } = plato;
  return (
    <Tarjeta
      titulo="Variantes"
      explica="Tamaños de un mismo plato, como 1/4 o entero. Cada una tiene su precio."
      accion={
        <Boton
          icono={Plus}
          motivo={plato.activo ? null : 'Primero reactiva el plato'}
          onClick={() => {
            setCreando(true);
          }}
        >
          Nueva variante
        </Boton>
      }
    >
      {plato.variantes.length === 0 ? (
        <Vacio icono={BookCopy} titulo="Tiene un solo tamaño" />
      ) : (
        <ul className="renglones">
          {plato.variantes.map((variante) => (
            <li key={variante.id}>
              <span className="renglon-icono">
                <BookCopy size={19} aria-hidden />
              </span>
              <span>
                <Link to={conFiltros(`/carta/platos/${String(variante.id)}`)}>
                  {variante.nombre}
                </Link>
                {!variante.activo && <small>Archivada</small>}
              </span>
            </li>
          ))}
        </ul>
      )}
      {creando && (
        <FormularioDeRecurso
          recurso="productos"
          previos={{ ...comunes, variante_de_id: id }}
          alCerrar={() => {
            setCreando(false);
          }}
          alGuardar={(nueva) => {
            setCreando(false);
            if (nueva !== undefined) void navegar(conFiltros(`/carta/platos/${String(nueva)}`));
          }}
        />
      )}
    </Tarjeta>
  );
}

function Ficha({ plato, recargar }: { plato: Plato; recargar: () => void }) {
  const { capacidades } = useSesion();
  const conFiltros = useConFiltros();
  const categorias = useNombres('categorias');
  const platos = useNombres('productos');
  const areas = useNombres('areas');
  const area = areas.get(String(plato.area_preparacion_id));
  const principal = plato.variante_de_id;
  return (
    <>
      <Detalle
        titulo={plato.nombre}
        estado={plato.activo ? undefined : 'archivado'}
        datos={[
          { nombre: 'Categoría', valor: categorias.get(String(plato.categoria_id)) ?? '–' },
          ...(principal === null
            ? []
            : [
                {
                  nombre: 'Variante de',
                  valor: (
                    <Link to={conFiltros(`/carta/platos/${String(principal)}`)}>
                      {platos.get(String(principal)) ?? 'Plato principal'}
                    </Link>
                  ),
                },
              ]),
          ...(area === undefined ? [] : [{ nombre: 'Se prepara en', valor: area }]),
          ...RECURSOS.productos.columnas
            .filter(({ clave }) => clave !== 'nombre')
            .map((columna) => ({ nombre: columna.titulo, valor: textoDe(columna, plato) })),
          { nombre: 'Usa bolsa plástica', valor: plato['aplica_icbper'] === true ? 'Sí' : 'No' },
          ...(plato.descripcion === null
            ? []
            : [{ nombre: 'Descripción', valor: plato.descripcion }]),
        ]}
        acciones={<AccionesDeRecurso recurso="productos" fila={plato} alCambiar={recargar} />}
      />
      <div className="bloques">
        <PreciosDelPlato plato={plato} recargar={recargar} />
        {capacidades.has('agotado.marcar') && <Disponibilidad plato={plato} />}
        {capacidades.has('receta.ver') && (
          <Receta
            dueno={{
              id: plato.id,
              ruta: `${RUTAS.productos.ruta}/${String(plato.id)}/receta`,
              activo: plato.activo,
            }}
          />
        )}
        <OpcionesDelPlato plato={plato} recargar={recargar} />
        {principal === null && <VariantesDelPlato plato={plato} />}
      </div>
    </>
  );
}

export function DetalleDePlato() {
  const { id = '' } = useParams();
  const conFiltros = useConFiltros();
  const consulta = useConsulta<Plato>('productos', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(plato) =>
        plato.tipo === 'combo' ? (
          <Navigate to={conFiltros(`/carta/combos/${id}`)} replace />
        ) : (
          <Ficha
            key={plato.id}
            plato={plato}
            recargar={() => {
              if (consulta.tipo === 'lista') consulta.recargar();
            }}
          />
        )
      }
    </SegunConsulta>
  );
}

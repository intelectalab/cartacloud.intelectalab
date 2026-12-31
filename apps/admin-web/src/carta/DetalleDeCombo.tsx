import { ArrowLeftRight, Pencil, Utensils } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { RECURSOS, textoDe } from '../recursos/recursos';
import { useNombres } from '../recursos/useTodo';
import { numero, soles } from '../util/formato';
import { PreciosDelPlato } from './PreciosDelPlato';
import type { Combo } from './tipos';

const PLATOS: readonly DefinicionDeCampo[] = RECURSOS.combos.campos.filter(
  ({ clave }) => clave === 'componentes',
);

function PlatosDelCombo({ combo, recargar }: { combo: Combo; recargar: () => void }) {
  const conFiltros = useConFiltros();
  const areas = useNombres('areas');
  const [abierto, setAbierto] = useState(false);
  const areaDe = (area: number | null) =>
    areas.get(String(area ?? combo.area_preparacion_id)) ?? 'Sin área de preparación';
  return (
    <Tarjeta
      titulo="Platos del combo"
      explica="En la comanda, cada plato va a su propia área."
      accion={
        <Boton
          icono={Pencil}
          motivo={combo.activo ? null : 'Primero reactiva el combo'}
          onClick={() => {
            setAbierto(true);
          }}
        >
          Cambiar platos
        </Boton>
      }
    >
      <ul className="renglones">
        {combo.componentes.map((componente) => (
          <li key={componente.id}>
            <span className="renglon-icono">
              <Utensils size={19} aria-hidden />
            </span>
            <span className="recortado">
              {numero(componente.cantidad_mil)} ×{' '}
              <Link to={conFiltros(`/carta/platos/${String(componente.producto_id)}`)}>
                {componente.nombre}
              </Link>
              <small>
                {areaDe(componente.area_preparacion_id)}
                {!componente.activo && ' · Archivado'}
              </small>
              {componente.sustitutos.map((sustituto) => (
                <small key={sustituto.producto_id} className="con-marca">
                  <ArrowLeftRight size={14} aria-hidden />
                  {sustituto.nombre}
                  {sustituto.recargo_cent === 0
                    ? ', sin recargo'
                    : `, + ${soles(sustituto.recargo_cent)}`}
                  {!sustituto.activo && ' · Archivado'}
                </small>
              ))}
            </span>
          </li>
        ))}
      </ul>
      {abierto && (
        <FormularioCorto
          titulo={`Platos de ${combo.nombre}`}
          campos={PLATOS}
          inicial={combo}
          ruta={`${RUTAS.combos.ruta}/${String(combo.id)}/componentes`}
          hecho="El combo quedó actualizado."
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

function Ficha({ combo, recargar }: { combo: Combo; recargar: () => void }) {
  const categorias = useNombres('categorias');
  return (
    <>
      <Detalle
        titulo={combo.nombre}
        estado={combo.activo ? undefined : 'archivado'}
        datos={[
          { nombre: 'Categoría', valor: categorias.get(String(combo.categoria_id)) ?? '–' },
          ...RECURSOS.combos.columnas
            .filter(({ clave }) => clave !== 'nombre')
            .map((columna) => ({ nombre: columna.titulo, valor: textoDe(columna, combo) })),
          ...(combo.descripcion === null
            ? []
            : [{ nombre: 'Descripción', valor: combo.descripcion }]),
        ]}
        acciones={<AccionesDeRecurso recurso="combos" fila={combo} alCambiar={recargar} />}
      />
      <div className="bloques">
        <PlatosDelCombo combo={combo} recargar={recargar} />
        <PreciosDelPlato plato={combo} recargar={recargar} />
      </div>
    </>
  );
}

export function DetalleDeCombo() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Combo>('combos', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(combo) => (
        <Ficha
          key={combo.id}
          combo={combo}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

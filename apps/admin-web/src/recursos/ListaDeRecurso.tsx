import { Plus, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import type { Parametros } from '../api/cliente';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import type { Columna, Filtro } from '../componentes/tabla/Tabla';
import { useSesion } from '../estructura/sesion';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { accionesDeRecurso, useReactivar } from './acciones';
import { ArchivarRecurso } from './ArchivarRecurso';
import { FormularioDeRecurso } from './FormularioDeRecurso';
import {
  estaArchivado,
  palabrasDe,
  nuevo,
  RECURSOS,
  textoDe,
  type Fila,
  type NombreDeRecurso,
} from './recursos';

const EXPORTABLES: ReadonlySet<NombreDeRecurso> = new Set(['insumos', 'proveedores']);

type Abierto = { tipo: 'crear' } | { tipo: 'editar' | 'archivar'; fila: Fila };

export function ListaDeRecurso({
  recurso: nombre,
  icono,
  filtros = [],
  otrasColumnas = [],
  parametros = {},
}: {
  recurso: NombreDeRecurso;
  icono: LucideIcon;
  filtros?: readonly Filtro[];
  otrasColumnas?: readonly Columna<Fila>[];
  parametros?: Parametros;
}) {
  const recurso = RECURSOS[nombre];
  const { local } = useFiltros();
  const sesion = useSesion();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState<Abierto | null>(null);
  const [version, setVersion] = useState(0);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    setVersion(version + 1);
    if (nombre === 'locales') sesion.recargar();
  };
  const reactivar = useReactivar(recurso, terminar);
  const abrirOTerminar = (id?: number | string) => {
    if (recurso.abrirAlCrear !== true || id === undefined) terminar();
    else void navegar(conFiltros(`${recurso.base}/${encodeURIComponent(id)}`));
  };
  const puede = recurso.permiso === undefined || sesion.capacidadesDeEmpresa.has(recurso.permiso);
  const insigniaDe = (fila: Fila) =>
    estaArchivado(recurso, fila)
      ? palabrasDe(recurso).hecho
      : fila['de_fabrica'] === true
        ? 'de fábrica'
        : null;
  return (
    <>
      <TablaPorCursor<Fila>
        nombre={recurso.plural}
        ruta={recurso.ruta}
        {...(EXPORTABLES.has(nombre) ? { exportar: nombre } : {})}
        parametros={recurso.porLocal ? { ...parametros, local_id: local } : parametros}
        version={version}
        icono={icono}
        vacia={`Tus ${recurso.plural} aparecerán aquí`}
        filtros={filtros}
        columnas={[
          ...recurso.columnas.map((columna) => ({
            id: columna.clave,
            titulo: columna.titulo,
            numerica: columna.numerica ?? false,
            valor: (fila: Fila) => textoDe(columna, fila),
            ...(columna.clave === recurso.titulo ? { insignia: insigniaDe } : {}),
          })),
          ...otrasColumnas,
        ]}
        claveDe={(fila) => String(fila.id)}
        destinoDe={(fila) => `${recurso.base}/${encodeURIComponent(fila.id)}`}
        {...(puede
          ? {
              accionesDe: (fila: Fila) =>
                accionesDeRecurso(
                  recurso,
                  fila,
                  (tipo) => {
                    setAbierto({ tipo, fila });
                  },
                  reactivar,
                  nombre === 'usuarios' && fila.id === sesion.id,
                ),
            }
          : {})}
        accionPrincipal={
          puede && (
            <Boton
              icono={Plus}
              variante="principal"
              onClick={() => {
                setAbierto({ tipo: 'crear' });
              }}
            >
              {nuevo(recurso)}
            </Boton>
          )
        }
      />
      {abierto?.tipo === 'crear' && (
        <FormularioDeRecurso recurso={nombre} alCerrar={cerrar} alGuardar={abrirOTerminar} />
      )}
      {abierto?.tipo === 'editar' && (
        <FormularioDeRecurso
          recurso={nombre}
          fila={abierto.fila}
          alCerrar={cerrar}
          alGuardar={terminar}
        />
      )}
      {abierto?.tipo === 'archivar' && (
        <ArchivarRecurso
          recurso={recurso}
          fila={abierto.fila}
          alCerrar={cerrar}
          alArchivar={terminar}
        />
      )}
    </>
  );
}

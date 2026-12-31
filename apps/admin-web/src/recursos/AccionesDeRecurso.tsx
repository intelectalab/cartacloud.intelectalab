import { Archive, Pencil, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { useSesion } from '../estructura/sesion';
import { ArchivarRecurso } from './ArchivarRecurso';
import { FormularioDeRecurso } from './FormularioDeRecurso';
import { nombreDe, palabrasDe, RECURSOS, type Fila, type NombreDeRecurso } from './recursos';
import { accionesDeRecurso, useReactivar } from './acciones';

const ICONOS = { editar: Pencil, archivar: Archive, desactivar: Archive, reactivar: RotateCcw };

export function AccionesDeRecurso({
  recurso: nombre,
  fila,
  soloIconos = false,
  alCambiar,
}: {
  recurso: NombreDeRecurso;
  fila: Fila;
  soloIconos?: boolean;
  alCambiar: () => void;
}) {
  const recurso = RECURSOS[nombre];
  const { capacidadesDeEmpresa } = useSesion();
  const [abierto, setAbierto] = useState<'editar' | 'archivar' | null>(null);
  const reactivar = useReactivar(recurso, alCambiar);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    alCambiar();
  };
  const textos = {
    editar: 'Editar',
    archivar: palabrasDe(recurso).baja,
    desactivar: palabrasDe(recurso).baja,
    reactivar: 'Reactivar',
  };
  if (recurso.permiso !== undefined && !capacidadesDeEmpresa.has(recurso.permiso)) return null;
  return (
    <>
      {accionesDeRecurso(recurso, fila, setAbierto, reactivar).map(({ tipo, motivo, alUsar }) => {
        const comunes = { icono: ICONOS[tipo], motivo: motivo ?? null, onClick: alUsar };
        return soloIconos ? (
          <Boton
            key={tipo}
            {...comunes}
            nombre={`${textos[tipo]} ${nombreDe(recurso, fila)}`}
            variante="tenue"
          />
        ) : (
          <Boton key={tipo} {...comunes}>
            {textos[tipo]}
          </Boton>
        );
      })}
      {abierto === 'editar' && (
        <FormularioDeRecurso recurso={nombre} fila={fila} alCerrar={cerrar} alGuardar={terminar} />
      )}
      {abierto === 'archivar' && (
        <ArchivarRecurso recurso={recurso} fila={fila} alCerrar={cerrar} alArchivar={terminar} />
      )}
    </>
  );
}

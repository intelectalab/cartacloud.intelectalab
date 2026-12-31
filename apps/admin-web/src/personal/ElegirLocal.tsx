import { Store } from 'lucide-react';
import { Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';

export function ElegirLocal({ para }: { para: string }) {
  const { locales } = useSesion();
  const { elegirLocal } = useFiltros();
  return (
    <Vacio
      icono={Store}
      titulo={`Elige un local para ${para}`}
      accion={
        <ListaDesplegable
          nombre="Local"
          valor={null}
          sinElegir="Elige un local"
          opciones={locales.map(({ id, nombre }) => ({ valor: id, nombre }))}
          alElegir={elegirLocal}
        />
      }
    />
  );
}

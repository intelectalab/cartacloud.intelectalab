import { Scale } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta, soles } from '../util/formato';
import { Diferencia } from './Diferencia';
import type { TurnoDeCaja } from './tipos';

const monto = (centimos: number | null) => (centimos === null ? 'Sin cerrar' : soles(centimos));

export function Arqueos() {
  const { local, desde, hasta } = useFiltros();
  return (
    <TablaPorCursor<TurnoDeCaja>
      nombre="arqueos"
      ruta="turnosDeCaja"
      exportar="turnos"
      parametros={{ local_id: local, desde, hasta }}
      icono={Scale}
      vacia="Tus turnos de caja aparecerán aquí"
      sinBusqueda="Usa el filtro por estado"
      claveDe={({ id }) => id}
      destinoDe={({ id }) => `/caja/turnos/${id}`}
      filtros={[
        {
          id: 'estado',
          nombre: 'Estado',
          opciones: [
            { valor: 'abierto', nombre: 'Abierto' },
            { valor: 'cerrado', nombre: 'Cerrado' },
          ],
        },
      ]}
      columnas={[
        {
          id: 'dia',
          titulo: 'Día',
          valor: ({ dia_operativo }) => dia_operativo,
          celda: ({ dia_operativo }) => fechaCorta(dia_operativo),
        },
        { id: 'caja', titulo: 'Caja', valor: ({ caja }) => caja },
        { id: 'local', titulo: 'Local', valor: (turno) => turno.local },
        { id: 'cajero', titulo: 'Lo abrió', valor: ({ abrio }) => abrio },
        {
          id: 'esperado',
          titulo: 'Esperado',
          numerica: true,
          valor: ({ esperado_cent }) => esperado_cent,
          celda: ({ esperado_cent }) => monto(esperado_cent),
        },
        {
          id: 'declarado',
          titulo: 'Contado',
          numerica: true,
          valor: ({ declarado_cent }) => declarado_cent,
          celda: ({ declarado_cent }) => monto(declarado_cent),
        },
        {
          id: 'diferencia',
          titulo: 'Diferencia',
          numerica: true,
          valor: ({ diferencia_cent }) => diferencia_cent,
          celda: ({ diferencia_cent }) => <Diferencia centimos={diferencia_cent} />,
        },
      ]}
    />
  );
}

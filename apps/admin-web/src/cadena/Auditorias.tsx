import { ClipboardCheck } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta, porcentaje } from '../util/formato';
import type { Auditorias as Reporte } from './tipos';

export function Auditorias() {
  const { desde, hasta } = useFiltros();
  const consulta = useConsulta<Reporte>('auditorias', { desde, hasta });
  return (
    <TablaCompleta<Reporte['datos'][number]>
      nombre="última auditoría de cada local"
      consulta={consulta}
      filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
      icono={ClipboardCheck}
      vacia="Las auditorías firmadas aparecerán aquí"
      claveDe={({ local_id }) => String(local_id)}
      destinoDe={({ local_id }) =>
        `/personal?ver=listas&de=listas&momento=auditoria&local=${String(local_id)}`
      }
      columnas={[
        { id: 'local', titulo: 'Local', valor: ({ local }) => local },
        {
          id: 'auditorias',
          titulo: 'Auditorías',
          numerica: true,
          valor: ({ auditorias }) => auditorias,
        },
        {
          id: 'fecha',
          titulo: 'Última',
          valor: ({ firmada_en }) => firmada_en,
          celda: ({ firmada_en }) => (firmada_en === null ? '–' : fechaCorta(firmada_en)),
        },
        {
          id: 'puntaje',
          titulo: 'Puntaje de la última',
          numerica: true,
          valor: ({ puntaje_bp }) => puntaje_bp,
          celda: ({ puntaje_bp }) => (puntaje_bp === null ? '–' : porcentaje(puntaje_bp)),
        },
      ]}
    />
  );
}

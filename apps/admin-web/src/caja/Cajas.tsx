import { MonitorSmartphone } from 'lucide-react';
import type { Consulta } from '../api/contexto';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { fechaCorta } from '../util/formato';
import type { EstadoDeCaja } from './tipos';

export function Cajas({ consulta }: { consulta: Consulta<EstadoDeCaja[]> }) {
  return (
    <TablaCompleta<EstadoDeCaja>
      nombre="cajas"
      consulta={consulta}
      filasDe={consulta.tipo === 'lista' ? consulta.datos : []}
      icono={MonitorSmartphone}
      vacia="Tus cajas aparecerán aquí"
      claveDe={({ id }) => String(id)}
      destinoDe={({ id }) => `/configuracion/cajas/${String(id)}`}
      columnas={[
        { id: 'nombre', titulo: 'Caja', valor: ({ nombre }) => nombre },
        { id: 'local', titulo: 'Local', valor: (caja) => caja.local },
        {
          id: 'turno',
          titulo: 'Turno',
          valor: ({ turno_id }) => (turno_id === null ? 'Cerrado' : 'Abierto'),
          celda: ({ turno_id }) => (
            <span className={`insignia${turno_id === null ? '' : ' insignia-bien'}`}>
              {turno_id === null ? 'Cerrado' : 'Abierto'}
            </span>
          ),
        },
        { id: 'cajero', titulo: 'Lo abrió', valor: ({ abrio }) => abrio ?? 'Nadie' },
        {
          id: 'desde',
          titulo: 'Desde',
          valor: ({ abierto_en }) => abierto_en,
          celda: ({ abierto_en }) => (abierto_en === null ? 'Sin turno' : fechaCorta(abierto_en)),
        },
        { id: 'equipo', titulo: 'Equipo', valor: ({ equipo }) => equipo ?? 'Sin equipo' },
        {
          id: 'contacto',
          titulo: 'Última conexión',
          valor: ({ ultimo_contacto }) => ultimo_contacto,
          celda: ({ ultimo_contacto }) =>
            ultimo_contacto === null ? 'Todavía no se conecta' : fechaCorta(ultimo_contacto),
        },
        {
          id: 'sin_subir',
          titulo: 'Sin subir',
          valor: ({ sin_subir }) => sin_subir,
          celda: ({ equipo, sin_subir, sin_subir_en }) =>
            equipo === null
              ? 'Sin equipo'
              : sin_subir === null || sin_subir_en === null
                ? 'Sin dato'
                : `${String(sin_subir)}, al ${fechaCorta(sin_subir_en)}`,
        },
      ]}
    />
  );
}

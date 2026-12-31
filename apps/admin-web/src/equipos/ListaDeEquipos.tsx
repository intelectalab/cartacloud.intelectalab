import { MonitorSmartphone } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import type { CajaConEquipo } from './tipos';

export function ListaDeEquipos() {
  const { local } = useFiltros();
  return (
    <TablaPorCursor<CajaConEquipo>
      nombre="cajas con equipo"
      ruta="equipos"
      parametros={{ local_id: local }}
      icono={MonitorSmartphone}
      vacia="Crea una caja para activar su equipo"
      columnas={[
        { id: 'caja', titulo: 'Caja', valor: ({ caja }) => caja },
        { id: 'local', titulo: 'Local', valor: (fila) => fila.local },
        {
          id: 'equipo',
          titulo: 'Equipo',
          valor: ({ equipo, codigo_vence_en }) =>
            equipo?.nombre ?? (codigo_vence_en === null ? 'Sin equipo' : 'Esperando su código'),
        },
        {
          id: 'series',
          titulo: 'Series',
          valor: ({ series }) => series.map(({ serie }) => serie).join(', ') || 'Sin series',
        },
        {
          id: 'contacto',
          titulo: 'Última conexión',
          valor: ({ equipo }) =>
            equipo === null
              ? 'Sin dato'
              : equipo.ultimo_contacto === null
                ? 'Todavía no se conecta'
                : fechaCorta(equipo.ultimo_contacto),
        },
      ]}
      claveDe={({ caja_id }) => String(caja_id)}
      destinoDe={({ caja_id }) => `/configuracion/equipos/${String(caja_id)}`}
    />
  );
}

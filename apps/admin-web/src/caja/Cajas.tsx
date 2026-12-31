import { MonitorSmartphone } from 'lucide-react';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import type { EstadoDeCaja } from './tipos';

export function Cajas() {
  const { local } = useFiltros();
  const consulta = usePeticion('estadoDeCajas', JSON.stringify(local), async (cliente, senal) => {
    const parametros = { local_id: local };
    const { datos } = await cliente.leer<{ datos: EstadoDeCaja[] }>(
      RUTAS.estadoDeCajas.ruta,
      parametros,
      senal,
    );
    return datos;
  });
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
      ]}
    />
  );
}

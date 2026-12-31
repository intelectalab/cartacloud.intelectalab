import { Server } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import { estadoDelNodo, type LocalConNodo } from './tipos';

export function ListaDeNodos() {
  const { local } = useFiltros();
  return (
    <TablaPorCursor<LocalConNodo>
      nombre="programas de cada local"
      ruta="nodos"
      parametros={{ local_id: local }}
      icono={Server}
      vacia="Crea un local para activar su programa"
      columnas={[
        { id: 'local', titulo: 'Local', valor: (fila) => fila.local },
        { id: 'estado', titulo: 'Estado', valor: estadoDelNodo },
        {
          id: 'contacto',
          titulo: 'Última conexión',
          valor: ({ nodo }) =>
            nodo === null
              ? 'Sin dato'
              : nodo.ultimo_contacto === null
                ? 'Todavía no se conecta'
                : fechaCorta(nodo.ultimo_contacto),
        },
      ]}
      claveDe={({ local_id }) => String(local_id)}
      destinoDe={({ local_id }) => `/configuracion/programa-local/${String(local_id)}`}
    />
  );
}

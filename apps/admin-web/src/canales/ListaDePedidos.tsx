import { RefreshCw, ShoppingBag } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { soles } from '../util/formato';
import { CANALES_PROPIOS, ESTADOS_DE_PEDIDO, momento, nombreEn, type Pedido } from './tipos';

export function ListaDePedidos({
  local,
  desde,
  hasta,
}: {
  local: string;
  desde: string;
  hasta: string;
}) {
  const [version, setVersion] = useState(0);
  return (
    <TablaPorCursor<Pedido>
      nombre="pedidos"
      ruta="pedidosEnLinea"
      parametros={{ local_id: local, desde, hasta }}
      version={version}
      icono={ShoppingBag}
      vacia="Los pedidos de tu carta aparecerán aquí"
      filtros={[
        { id: 'estado', nombre: 'Estado', opciones: ESTADOS_DE_PEDIDO },
        { id: 'canal', nombre: 'Cómo pidió', opciones: CANALES_PROPIOS },
      ]}
      claveDe={({ id }) => id}
      destinoDe={({ id }) => `/canales/pedidos/${id}`}
      columnas={[
        { id: 'codigo', titulo: 'Pedido', valor: ({ codigo }) => codigo },
        {
          id: 'canal',
          titulo: 'Cómo pidió',
          valor: ({ canal, mesa }) =>
            mesa === null ? nombreEn(CANALES_PROPIOS, canal) : `Mesa ${String(mesa)}`,
        },
        { id: 'nombre', titulo: 'Para', valor: ({ nombre }) => nombre ?? 'Sin nombre' },
        { id: 'creado', titulo: 'Hora', valor: ({ creado_en }) => momento(creado_en) },
        {
          id: 'total',
          titulo: 'Total',
          numerica: true,
          valor: ({ total_cent }) => soles(total_cent),
        },
        {
          id: 'estado',
          titulo: 'Estado',
          valor: ({ estado }) => nombreEn(ESTADOS_DE_PEDIDO, estado),
        },
      ]}
      accionPrincipal={
        <Boton
          icono={RefreshCw}
          onClick={() => {
            setVersion(version + 1);
          }}
        >
          Actualizar
        </Boton>
      }
    />
  );
}

import { ClipboardList, Plus } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { fechaCorta, soles } from '../util/formato';
import { FormularioDeOrden } from './FormularioDeOrden';
import { comoOpciones, ESTADOS_DE_ORDEN, type Orden } from './tipos';
import { useFiltroDeProveedor } from './useFiltroDeProveedor';

export function Ordenes({ local }: { local: string }) {
  const proveedor = useFiltroDeProveedor();
  const { desde, hasta } = useFiltros();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [creando, setCreando] = useState(false);
  return (
    <>
      <TablaPorCursor<Orden>
        key={local}
        nombre="órdenes de compra"
        ruta="ordenesDeCompra"
        exportar="ordenes_compra"
        parametros={{ local_id: local, desde, hasta }}
        sinBusqueda="Usa el filtro por estado"
        icono={ClipboardList}
        vacia="No hay órdenes en estas fechas"
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/compras/ordenes/${String(id)}`}
        filtros={[
          { id: 'estado', nombre: 'Estado', opciones: comoOpciones(ESTADOS_DE_ORDEN) },
          ...proveedor,
        ]}
        columnas={[
          { id: 'numero', titulo: 'Orden', valor: ({ numero }) => numero },
          { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
          { id: 'proveedor', titulo: 'Proveedor', valor: ({ proveedor }) => proveedor },
          { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_ORDEN[estado] },
          {
            id: 'entrega',
            titulo: 'Entrega',
            valor: ({ entrega_en }) => (entrega_en === null ? 'Sin fecha' : fechaCorta(entrega_en)),
          },
          {
            id: 'total',
            titulo: 'Total',
            numerica: true,
            valor: ({ total_cent }) => soles(total_cent),
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Nueva orden
          </Boton>
        }
      />
      {creando && (
        <FormularioDeOrden
          local={local}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={({ id }) => {
            void navegar(conFiltros(`/compras/ordenes/${String(id)}`));
          }}
        />
      )}
    </>
  );
}

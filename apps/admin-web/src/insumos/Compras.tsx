import { Plus, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { RegistrarCompra } from '../compras/RegistrarCompra';
import { comoOpciones, ESTADOS_DE_CUENTA } from '../compras/tipos';
import { useFiltroDeProveedor } from '../compras/useFiltroDeProveedor';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta, soles } from '../util/formato';
import { COMPROBANTES_DE_COMPRA, nombreDeOpcion, type Compra } from './tipos';

export function Compras({ local }: { local: string }) {
  const { desde, hasta } = useFiltros();
  const proveedor = useFiltroDeProveedor();
  const [creando, setCreando] = useState(false);
  return (
    <>
      <TablaPorCursor<Compra>
        key={local}
        nombre="compras"
        ruta="recepciones"
        exportar="recepciones"
        parametros={{ local_id: local, desde, hasta }}
        sinBusqueda="Elige las fechas arriba"
        icono={ShoppingCart}
        vacia="No hay compras en estas fechas"
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/compras/recibidas/${String(id)}`}
        filtros={[
          { id: 'estado', nombre: 'Pago', opciones: comoOpciones(ESTADOS_DE_CUENTA) },
          ...proveedor,
          {
            id: 'tipo_comprobante',
            nombre: 'Comprobante',
            opciones: COMPROBANTES_DE_COMPRA,
          },
        ]}
        columnas={[
          { id: 'fecha', titulo: 'Fecha', valor: ({ recibido_en }) => fechaCorta(recibido_en) },
          { id: 'proveedor', titulo: 'Proveedor', valor: ({ proveedor }) => proveedor },
          {
            id: 'comprobante',
            titulo: 'Comprobante',
            valor: ({ tipo_comprobante, doc_proveedor }) =>
              [nombreDeOpcion(COMPROBANTES_DE_COMPRA, tipo_comprobante), doc_proveedor]
                .filter(Boolean)
                .join(' '),
          },
          {
            id: 'estado',
            titulo: 'Pago',
            valor: ({ estado }) => (estado === null ? 'Sin deuda' : ESTADOS_DE_CUENTA[estado]),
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
            Registrar compra
          </Boton>
        }
      />
      {creando && (
        <RegistrarCompra
          local={local}
          alCerrar={() => {
            setCreando(false);
          }}
        />
      )}
    </>
  );
}

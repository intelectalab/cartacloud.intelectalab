import { Wallet } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { fechaCorta, soles } from '../util/formato';
import { comoOpciones, ESTADOS_DE_CUENTA, type Cuenta } from './tipos';
import { useFiltroDeProveedor } from './useFiltroDeProveedor';

export function CuentasPorPagar({ local }: { local: string }) {
  const proveedor = useFiltroDeProveedor();
  return (
    <TablaPorCursor<Cuenta>
      key={local}
      nombre="cuentas por pagar"
      ruta="cuentasPorPagar"
      exportar="cuentas_por_pagar"
      parametros={{ local_id: local }}
      sinBusqueda="Usa el filtro por estado"
      icono={Wallet}
      vacia="No debes nada a tus proveedores"
      claveDe={({ id }) => String(id)}
      destinoDe={({ id }) => `/compras/cuentas/${String(id)}`}
      filtros={[
        { id: 'estado', nombre: 'Estado', opciones: comoOpciones(ESTADOS_DE_CUENTA) },
        ...proveedor,
      ]}
      columnas={[
        { id: 'proveedor', titulo: 'Proveedor', valor: ({ proveedor }) => proveedor },
        {
          id: 'comprobante',
          titulo: 'Comprobante',
          valor: ({ doc_proveedor }) => doc_proveedor ?? 'Sin número',
        },
        {
          id: 'vence',
          titulo: 'Vence',
          valor: ({ vence_en }) => (vence_en === null ? 'Sin fecha' : fechaCorta(vence_en)),
        },
        { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_CUENTA[estado] },
        {
          id: 'monto',
          titulo: 'Monto',
          numerica: true,
          valor: ({ monto_cent }) => soles(monto_cent),
        },
        {
          id: 'saldo',
          titulo: 'Falta pagar',
          numerica: true,
          valor: ({ saldo_cent }) => soles(saldo_cent),
        },
      ]}
    />
  );
}

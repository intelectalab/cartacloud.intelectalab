import { CalendarX2, Truck, Users, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { CuentasPorPagar } from '../compras/CuentasPorPagar';
import { Ordenes } from '../compras/Ordenes';
import type { Saldos } from '../compras/tipos';
import { useFiltros } from '../estructura/filtros';
import { Compras } from '../insumos/Compras';
import { useConsultaSi } from '../insumos/consultas';
import { ElegirLocal } from '../personal/ElegirLocal';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { soles } from '../util/formato';
import { contar } from './contar';

function CifrasDePagos({ local }: { local: string | null }) {
  const consulta = useConsultaSi<Saldos>(local !== null, 'saldosPorPagar', { local_id: local });
  const saldos = consulta.tipo === 'lista' ? consulta.datos : null;
  return (
    <Cifras
      cifras={[
        {
          nombre: 'Por pagar',
          explica: 'Lo que este local debe a sus proveedores.',
          destino: '/compras?ver=pagar&estado=por_pagar',
          icono: Wallet,
          valor: contar(saldos?.saldo_cent, soles),
        },
        {
          nombre: 'Vencido',
          explica: 'La parte que debiste pagar antes de hoy.',
          destino: '/compras?ver=pagar&estado=vencida',
          icono: CalendarX2,
          valor: contar(saldos?.vencido_cent, soles),
        },
        {
          nombre: 'Proveedores con deuda',
          explica: 'A cuántos proveedores les debes algo.',
          destino: '/compras?ver=pagar&estado=por_pagar',
          icono: Users,
          valor: contar(saldos?.proveedores.length),
        },
      ]}
    />
  );
}

export function ComprasYPagos() {
  const { local } = useFiltros();
  const delLocal = (para: string, contenido: (local: string) => ReactNode) =>
    local === null ? <ElegirLocal para={para} /> : contenido(local);
  return (
    <>
      <CifrasDePagos local={local} />
      <Pestanas
        nombre="Compras y pagos"
        pestanas={[
          {
            id: 'ordenes',
            nombre: 'Órdenes',
            contenido: delLocal('ver sus órdenes', (id) => <Ordenes local={id} />),
          },
          {
            id: 'recibidas',
            nombre: 'Recibidas',
            contenido: delLocal('ver sus compras', (id) => <Compras local={id} />),
          },
          {
            id: 'pagar',
            nombre: 'Por pagar',
            contenido: delLocal('ver lo que debe', (id) => <CuentasPorPagar local={id} />),
          },
          {
            id: 'proveedores',
            nombre: 'Proveedores',
            contenido: <ListaDeRecurso recurso="proveedores" icono={Truck} />,
          },
        ]}
      />
    </>
  );
}

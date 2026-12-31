import { Cambio } from '../graficos/Cambio';
import { Contador } from '../graficos/Contador';
import { fechaCorta, soles } from '../util/formato';
import { cambioEnPuntosBasicos, type PeriodoAnterior } from './reportes';

export function VentaConCambio({
  venta,
  anterior,
}: {
  venta: number;
  anterior: PeriodoAnterior | null;
}) {
  const cambio = anterior && cambioEnPuntosBasicos(anterior.venta_neta_cent, venta);
  return (
    <span className="cifra-con-cambio">
      <Contador valor={venta} formato={soles} />
      {cambio !== null && <Cambio puntosBasicos={cambio} frente="frente al periodo anterior" />}
    </span>
  );
}

export const comparadoCon = (anterior: PeriodoAnterior | null): string =>
  anterior === null
    ? 'No hay ventas en el periodo anterior para comparar.'
    : `Del ${fechaCorta(anterior.desde)} al ${fechaCorta(anterior.hasta)} fue ${soles(anterior.venta_neta_cent)}.`;

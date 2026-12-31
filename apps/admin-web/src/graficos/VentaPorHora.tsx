import { enCuentas, enHora, type VentaPorHora as Hora } from '../paginas/reportes';
import { soles } from '../util/formato';
import { Serie } from './Serie';

export function VentaPorHora({ horas }: { horas: readonly Hora[] }) {
  return (
    <Serie
      nombre="Venta por hora"
      forma="columnas"
      puntos={horas.map(({ hora, venta_neta_cent, cuentas }) => ({
        nombre: enHora(hora),
        etiqueta: enHora(hora),
        valor: venta_neta_cent,
        texto: soles(venta_neta_cent),
        detalle: enCuentas(cuentas),
      }))}
    />
  );
}

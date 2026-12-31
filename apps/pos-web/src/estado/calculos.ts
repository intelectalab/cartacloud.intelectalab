import type { Canal, Cuenta, Producto } from '../datos/tipos';
import { precioVigente } from '../dominio/carta';
import { ofertasDe, type Ofertas } from '../dominio/promociones';
import { totalesDe, type Totales } from '../dominio/totales';
import { valorizar, type CuentaValorizada } from '../dominio/cuenta-por-cobrar';
import { fechaEn } from '../dominio/fechas';
import { montoPorBolsa, tasaVigente } from '../dominio/impuestos';
import type { Parametros } from '../parametros';
import type { Foto } from './tienda';

const ofertasPorCarta = new WeakMap<Foto['carta'], Ofertas>();

export function ofertasDeLaCarta(carta: Foto['carta']): Ofertas {
  const guardadas = ofertasPorCarta.get(carta);
  if (guardadas) return guardadas;
  const ofertas = ofertasDe(
    carta.promocion,
    carta.producto,
    carta.empresa[0]?.zonaHoraria ?? 'UTC',
  );
  ofertasPorCarta.set(carta, ofertas);
  return ofertas;
}

export const totalesConOfertas = ({ carta }: Foto, cuenta: Cuenta): Totales =>
  totalesDe(cuenta, ofertasDeLaCarta(carta));

export function valorizarCuenta(
  { carta, equipo }: Foto,
  cuenta: Cuenta,
  bolsas: number,
  ahora: number,
  parametros: Parametros,
): CuentaValorizada | null {
  const [empresa] = carta.empresa;
  const local = carta.local.find(({ id }) => id === equipo?.localId);
  if (!empresa || !local || cuenta.lineas.length === 0) return null;
  const fecha = fechaEn(new Date(ahora), empresa.zonaHoraria);
  const tasa = tasaVigente(fecha, carta.empresa_regimen, carta.tasa_impuesto);
  if (tasa === null) return null;
  return valorizar({
    cuenta,
    ofertas: ofertasDeLaCarta(carta),
    bolsas,
    montoPorBolsaCent: montoPorBolsa(fecha, carta.tasa_impuesto) ?? 0,
    recargoBp: local.recargoConsumoBp,
    tasa,
    parametros,
  });
}

export interface PlatoDeCarta {
  producto: Producto;
  precioCent: number | null;
  agotado: boolean;
  presentaciones: PlatoDeCarta[];
}

export function platosPara({ carta, equipo }: Foto, canal: Canal, ahora: number): PlatoDeCarta[] {
  const localId = equipo?.localId ?? 0;
  const agotados = new Set(carta.agotado.map(({ productoId }) => productoId));
  const preciosPorProducto = Map.groupBy(carta.precio, ({ productoId }) => productoId);
  const armar = (producto: Producto): PlatoDeCarta => ({
    producto,
    precioCent: precioVigente(
      { productoId: producto.id, canal, localId },
      carta.lista_precio,
      preciosPorProducto.get(producto.id) ?? [],
      ahora,
    ),
    agotado: agotados.has(producto.id),
    presentaciones: [],
  });
  const variantes = Map.groupBy(
    carta.producto.filter(({ varianteDeId }) => varianteDeId !== null),
    ({ varianteDeId }) => varianteDeId,
  );
  return carta.producto
    .filter(({ varianteDeId }) => varianteDeId === null)
    .map((producto) => {
      const propio = armar(producto);
      const otras = (variantes.get(producto.id) ?? []).map(armar);
      const presentaciones = otras.length === 0 ? [] : [propio, ...otras];
      return {
        ...propio,
        presentaciones: presentaciones.filter(({ precioCent }) => precioCent !== null),
      };
    })
    .filter(({ precioCent, presentaciones }) => precioCent !== null || presentaciones.length > 0)
    .sort((a, b) => a.producto.nombre.localeCompare(b.producto.nombre, 'es'));
}

export function nombreDeCuenta({ carta }: Foto, cuenta: Cuenta): string {
  if (cuenta.mesaId === null) return `Pedido ${String(cuenta.numeroPedido ?? '')}`;
  const mesa = carta.mesa.find(({ id }) => id === cuenta.mesaId);
  return mesa ? `Mesa ${String(mesa.numero)}` : 'Mesa';
}

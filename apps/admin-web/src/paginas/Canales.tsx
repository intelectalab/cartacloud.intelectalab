import type { ReactNode } from 'react';
import { FilaDeEspera, QuienesSeFueron } from '../canales/FilaDeEspera';
import { ListaDePedidos } from '../canales/ListaDePedidos';
import { ListaDeReservas } from '../canales/Reservas';
import { Pestanas } from '../componentes/Pestanas';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { ElegirLocal } from '../personal/ElegirLocal';

export function Canales() {
  const { local, desde, hasta } = useFiltros();
  const { capacidades } = useSesion();
  const enLocal = (para: string, contenido: (elegido: string) => ReactNode) =>
    local === null ? <ElegirLocal para={para} /> : contenido(local);
  return (
    <Pestanas
      nombre="Pedidos y reservas"
      pestanas={[
        {
          id: 'pedidos',
          nombre: 'Pedidos',
          permiso: 'pedido.tomar',
          contenido: enLocal('ver sus pedidos', (uno) => (
            <ListaDePedidos local={uno} desde={desde} hasta={hasta} />
          )),
        },
        {
          id: 'reservas',
          nombre: 'Reservas',
          permiso: 'mesa.abrir',
          contenido: enLocal('ver sus reservas', (uno) => <ListaDeReservas local={uno} />),
        },
        {
          id: 'fila',
          nombre: 'Fila',
          permiso: 'mesa.abrir',
          contenido: enLocal('ver su fila', (uno) => <FilaDeEspera local={uno} />),
        },
        {
          id: 'se-fueron',
          nombre: 'Se fueron',
          permiso: 'reporte.operativo',
          contenido: enLocal('ver quiénes no esperaron', (uno) => (
            <QuienesSeFueron local={uno} desde={desde} hasta={hasta} />
          )),
        },
      ].filter(({ permiso }) => capacidades.has(permiso))}
    />
  );
}

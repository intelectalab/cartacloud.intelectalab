import { Route, Routes } from 'react-router';
import { Fila } from './pantallas/Fila';
import { Listos } from './pantallas/Listos';
import { PantallaDeCarta } from './pantallas/PantallaDeCarta';
import { Reservar } from './pantallas/Reservar';
import { SeguirFila, SeguirPedido, SeguirReserva } from './pantallas/Seguir';
import { NoEsta } from './piezas/Espera';

export const Rutas = () => (
  <Routes>
    <Route path="/c/:codigo" element={<PantallaDeCarta />} />
    <Route path="/c/:codigo/reservar" element={<Reservar />} />
    <Route path="/c/:codigo/fila" element={<Fila />} />
    <Route path="/listos/:codigo" element={<Listos />} />
    <Route path="/pedido/:seguimiento" element={<SeguirPedido />} />
    <Route path="/reserva/:seguimiento" element={<SeguirReserva />} />
    <Route path="/fila/:seguimiento" element={<SeguirFila />} />
    <Route path="*" element={<NoEsta />} />
  </Routes>
);

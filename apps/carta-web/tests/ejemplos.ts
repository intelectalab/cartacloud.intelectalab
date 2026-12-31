import type { Carta, Plato, Portal } from '../src/tipos';

export const LOMO: Plato = {
  id: 1,
  categoria_id: 1,
  variante_de_id: null,
  nombre: 'Lomo saltado',
  descripcion: 'Con papas y arroz',
  foto_url: null,
  precio_cent: 3500,
  alergenos: ['Soya'],
  grupos: [
    {
      id: 1,
      nombre: 'Término',
      minimo: 1,
      maximo: 1,
      opciones: [
        { id: 11, nombre: 'Jugoso', precio_cent: 0 },
        { id: 12, nombre: 'Cocido', precio_cent: 0 },
      ],
    },
    {
      id: 2,
      nombre: 'Extras',
      minimo: 0,
      maximo: 2,
      opciones: [
        { id: 21, nombre: 'Huevo', precio_cent: 300 },
        { id: 22, nombre: 'Palta', precio_cent: 400 },
        { id: 23, nombre: 'Queso', precio_cent: 500 },
      ],
    },
  ],
};

export const CARTA: Carta = {
  categorias: [{ id: 1, nombre: 'Fondos' }],
  platos: [
    LOMO,
    { ...LOMO, id: 2, nombre: 'Chicha', precio_cent: 800, alergenos: null, grupos: [] },
  ],
};

export const PORTAL: Portal = {
  empresa: 'La Picantería',
  marca: {},
  local: { nombre: 'Centro', direccion: 'Jr. Unión 100' },
  tipo: 'mesa',
  portal: { titulo: null, texto: null, horario: null },
  legales: { terminos: 'Nuestros términos', privacidad: null, cambios: null },
  mesa: 7,
  canales: ['qr_mesa'],
  recibe_pedidos: true,
  confirma_mozo: true,
  recargo_consumo_bp: 1000,
  recargo_texto: null,
  bolsa_cent: 50,
  reservas: false,
  reserva_dias: 30,
  fila: false,
  delivery_minimo_cent: 0,
  zonas: [],
};

export const PEDIDO = {
  empresa: 'La Picantería',
  marca: {},
  local: PORTAL.local,
  codigo: 'M4',
  canal: 'qr_mesa',
  estado: 'por_confirmar',
  mesa: 7,
  para_llevar: false,
  forma_de_pago: 'en_caja',
  consumo_cent: 800,
  bolsas: 0,
  icbper_cent: 0,
  envio_cent: 0,
  total_cent: 800,
  motivo: null,
  puede_cancelar: true,
  lineas: [{ nombre: 'Chicha', cantidad_mil: 1000, total_cent: 800, nota: null, opciones: [] }],
};

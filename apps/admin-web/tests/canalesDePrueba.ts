import type { Peticion } from './ejemplos';

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const pagina = (datos: unknown[]) => responder({ datos, siguiente_cursor: null });

export const AJUSTES_DE_CANALES = {
  carta_publica: true,
  pide_en_mesa: true,
  confirma_mozo: true,
  pide_para_llevar: true,
  pide_delivery: true,
  delivery_minimo_cent: 3000,
  pide_autopedido: false,
  recibe_reservas: true,
  reserva_desde: '12:00',
  reserva_hasta: '22:00',
  reserva_cada_min: 30,
  reserva_dura_min: 120,
  reserva_antes_min: 60,
  reserva_dias: 30,
  reserva_confirma_local: true,
  usa_fila: true,
};

export const PEDIDO = {
  id: '6f9619ff-8b86-4d01-b42d-00cf4fc964ff',
  local_id: 1,
  codigo: 'D7',
  canal: 'delivery',
  estado: 'por_confirmar',
  puede_pasar_a: ['recibido', 'rechazado'],
  mesa: null,
  nombre: 'Lucía',
  telefono: '999000111',
  zona_nombre: 'Centro',
  direccion: 'Av. Lima 120',
  referencia: null,
  nota: null,
  para_llevar: true,
  forma_de_pago: 'al_recibir',
  bolsas: 1,
  consumo_cent: 5000,
  icbper_cent: 50,
  envio_cent: 700,
  total_cent: 5750,
  repartidor_id: null,
  repartidor: null,
  venta_id: null,
  motivo: null,
  creado_en: '2026-12-31T18:00:00Z',
  enlace: 'http://localhost:5195/pedido/1-abc',
  lineas: [
    {
      id: 1,
      nombre: 'Lomo saltado',
      cantidad_mil: 2000,
      total_cent: 5000,
      opciones: [{ nombre: 'Sin cebolla' }],
      nota: null,
    },
  ],
};

export const RESERVA = {
  id: 4,
  local_id: 1,
  nombre: 'Jorge',
  telefono: '999000222',
  personas: 4,
  origen: 'web',
  estado: 'pendiente',
  puede_pasar_a: ['confirmada', 'cancelada'],
  nota: null,
  motivo: null,
  cotizacion_id: null,
  ambiente: 'Terraza',
  inicio: '2027-01-02T01:00:00Z',
  enlace: 'http://localhost:5195/reserva/1-abc',
};

export const ESPERA = {
  id: '7f9619ff-8b86-4d01-b42d-00cf4fc964aa',
  nombre: 'Familia Soto',
  telefono: null,
  personas: 5,
  resultado: null,
  posicion: 1,
  estimado_min: null,
  registrado_en: '2026-12-31T18:00:00Z',
  avisado_en: null,
  enlace: null,
};

const ENLACES = {
  empresa: 'La Picantería',
  carta_publica: true,
  mesas_sin_codigo: 1,
  enlaces: [
    { id: 1, tipo: 'local', mesa: null, ambiente: null, direccion: 'http://localhost:5195/c/1-a' },
    { id: 2, tipo: 'mesa', mesa: 7, ambiente: 'Terraza', direccion: 'http://localhost:5195/c/1-b' },
    {
      id: 3,
      tipo: 'listos',
      mesa: null,
      ambiente: null,
      direccion: 'http://localhost:5195/listos/1-c',
    },
  ],
};

const REPORTE = {
  grupos: 10,
  sentados: 7,
  se_fueron: 3,
  personas_que_se_fueron: 11,
  espera_media_min: 18,
  espera_de_quienes_se_fueron_min: 32,
  por_hora: [{ clave: 20, grupos: 10, se_fueron: 3 }],
  por_tamano: [{ clave: 1, grupos: 10, se_fueron: 3 }],
};

export function canalesDePrueba({ metodo, ruta }: Peticion): Response | undefined {
  if (metodo !== 'GET') return undefined;
  switch (ruta) {
    case '/v1/pedidos-en-linea':
      return pagina([PEDIDO]);
    case '/v1/pedidos-en-linea/repartidores':
      return responder({ datos: [{ id: 9, nombre: 'Memo', puesto: 'Reparto' }] });
    case `/v1/pedidos-en-linea/${PEDIDO.id}`:
      return responder(PEDIDO);
    case '/v1/reservas':
      return pagina([RESERVA]);
    case '/v1/reservas/4':
      return responder(RESERVA);
    case '/v1/fila':
      return responder({ datos: [ESPERA] });
    case `/v1/fila/${ESPERA.id}`:
      return responder(ESPERA);
    case '/v1/reportes/fila':
      return responder(REPORTE);
    case '/v1/enlaces-publicos':
      return responder(ENLACES);
    case '/v1/zonas-reparto':
      return pagina([{ id: 5, local_id: 1, nombre: 'Centro', costo_cent: 700, activa: true }]);
    default:
      return undefined;
  }
}

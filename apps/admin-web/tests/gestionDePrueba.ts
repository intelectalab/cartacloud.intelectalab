import type { Peticion } from './ejemplos';

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const pagina = (datos: unknown[]) => responder({ datos, siguiente_cursor: null });

const ORDEN = {
  id: 3,
  numero: 12,
  local_id: 1,
  proveedor_id: 7,
  proveedor: 'Avícola de prueba',
  entrega_en: '2027-01-02',
  nota: null,
  total_cent: 24780,
  cantidad_de_insumos: 1,
  estado: 'parcial',
  creado_en: '2026-12-30T15:00:00+00:00',
  pidio: 'Persona de prueba',
  cancelado_por: null,
  cancelado_en: null,
  cancelado_motivo: null,
  lineas: [
    {
      insumo_id: 1,
      nombre: 'Ají amarillo',
      unidad_compra: 'kg',
      cantidad_compra_mil: 10000,
      precio_unit_cent: 2478,
      total_cent: 24780,
      recibido_mil: 6000,
      falta_mil: 4000,
    },
  ],
  fuera_de_la_orden: [],
  recepciones: [
    {
      id: 40,
      doc_proveedor: 'F001-20',
      total_cent: 14868,
      recibido_en: '2026-12-30T16:00:00+00:00',
    },
  ],
};

const CUENTA = {
  id: 8,
  local_id: 1,
  proveedor_id: 7,
  proveedor: 'Avícola de prueba',
  recepcion_id: 40,
  doc_proveedor: 'F001-20',
  monto_cent: 14868,
  saldo_cent: 10000,
  vence_en: '2026-12-29',
  estado: 'vencida',
  creado_en: '2026-12-30T16:00:00+00:00',
};

const PAGO = {
  id: 5,
  monto_cent: 4868,
  forma: 'efectivo',
  referencia: null,
  caja: 'Caja de prueba',
  pagado_en: '2026-12-30T17:00:00+00:00',
  registrado_por: 'Persona de prueba',
  anulado_en: null,
  anulado_por: null,
  anulado_motivo: null,
};

const REVISION = {
  id: 4,
  tipo: 'calculo_difiere',
  local_id: 1,
  local: 'Local de prueba A',
  titulo: 'El importe no coincide',
  que_paso: 'No coincide el total ni el plato 2.',
  nota: null as string | null,
  creado_en: '2026-12-30T15:00:00+00:00',
  resuelto_en: null as string | null,
  resuelto_por: null as string | null,
};

export const TURNO = '00000000-0000-4000-8000-0000000000aa';

export function crearGestionDePrueba() {
  let revision = { ...REVISION };
  return ({ metodo, ruta, cuerpo, parametros }: Peticion): Response | undefined => {
    const camino = ruta.replace('/v1/', '');
    if (camino === 'exportaciones') return new Response(new Blob(['archivo']), { status: 200 });
    if (camino === 'revisiones/4/resolucion') {
      revision = {
        ...revision,
        nota: (cuerpo as { nota: string }).nota,
        resuelto_en: '2026-12-31T15:00:00+00:00',
        resuelto_por: 'Persona de prueba',
      };
      return responder(revision);
    }
    if (metodo !== 'GET') return undefined;
    switch (camino) {
      case 'revisiones':
        return pagina(parametros['estado'] === 'resuelta' ? [] : [revision]);
      case 'revisiones/4':
        return responder({
          ...revision,
          que_hacer: 'Compara el comprobante con lo que cobraste.',
          equipo: 'Caja de prueba',
          turno_id: null,
          insumo_id: null,
          venta: {
            numero_pedido: 31,
            caja: 'Caja de prueba',
            cajero: 'Persona de prueba',
            cobrada_en: '2026-12-30T15:00:00+00:00',
            total_cent: 4000,
            estado: 'pagada',
            comprobantes: ['B001-00000031'],
          },
        });
      case 'reportes/revisiones':
        return responder({ pendientes: 1, por_tipo: { calculo_difiere: 1 } });
      case 'ordenes-compra':
        return pagina([ORDEN]);
      case 'ordenes-compra/3':
        return responder(ORDEN);
      case 'cuentas-por-pagar':
        return pagina([CUENTA]);
      case 'cuentas-por-pagar/cajas':
        return responder({
          datos: [{ turno_id: TURNO, caja: 'Caja de prueba', abrio: 'Persona A' }],
        });
      case 'cuentas-por-pagar/8':
        return responder({ ...CUENTA, pagos: [PAGO] });
      case 'reportes/cuentas-por-pagar':
        return responder({
          saldo_cent: 10000,
          vencido_cent: 10000,
          proveedores: [{ proveedor_id: 7, proveedor: 'Avícola de prueba', saldo_cent: 10000 }],
        });
      default:
        return undefined;
    }
  };
}

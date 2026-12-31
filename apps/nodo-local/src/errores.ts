import type { Objeto } from './tipos.ts';

const ERRORES = {
  no_autorizado: [
    401,
    'Este equipo no puede entrar',
    'Actívalo en el panel, en Equipos de caja, y vuelve a intentarlo.',
  ],
  origen_no_permitido: [
    403,
    'Página no permitida',
    'Abre el punto de venta desde su dirección de siempre.',
  ],
  persona_no_valida: [
    403,
    'Identifícate otra vez',
    'La persona que opera el equipo no trabaja en este local. Vuelve a entrar con tu PIN.',
  ],
  sin_capacidad: [
    403,
    'No tienes este permiso',
    'Pide a tu supervisor que lo haga o que te dé el permiso.',
  ],
  equipo_no_puede: [403, 'Este equipo no cobra', 'Cobra desde una caja.'],
  no_encontrado: [404, 'No lo encontramos', 'Actualiza la pantalla y vuelve a intentarlo.'],
  datos_invalidos: [422, 'Hay datos incorrectos', 'Actualiza la pantalla y vuelve a intentarlo.'],
  nodo_sin_registrar: [
    503,
    'Falta activar el programa del local',
    'Crea su código en el panel, en Programa del local, y escríbelo en esta computadora.',
  ],
  nodo_revocado: [
    503,
    'El programa del local fue retirado',
    'Actívalo otra vez con un código nuevo del panel.',
  ],
  error_interno: [
    500,
    'Algo falló en el programa del local',
    'Vuelve a intentarlo. Si sigue, reinicia la computadora donde está instalado.',
  ],
  operacion_reutilizada: [
    409,
    'La operación ya se usó con otros datos',
    'Actualiza la pantalla y vuelve a hacerla.',
  ],
  trabajo_reutilizado: [
    409,
    'La impresión ya se usó con otros datos',
    'Vuelve a imprimir desde la pantalla.',
  ],
  cuenta_cambio: [
    409,
    'La cuenta cambió',
    'Otra persona la modificó. Revisa cómo quedó y vuelve a intentarlo.',
  ],
  cuenta_cerrada: [
    409,
    'La cuenta ya se cerró',
    'Abre otra cuenta en la mesa si necesitas agregar algo.',
  ],
  cuenta_en_cobro: [
    409,
    'La cuenta se está cobrando',
    'Espera a que la caja termine o pide que la suelte.',
  ],
  mesa_ocupada: [409, 'La mesa está ocupada', 'Elige otra mesa o une las cuentas.'],
  linea_enviada: [409, 'El plato ya se envió', 'Para retirarlo, anúlalo con una causa.'],
  linea_en_envio: [
    409,
    'El plato todavía no sale en cocina',
    'Resuelve primero la impresión pendiente.',
  ],
  linea_sin_enviar: [
    409,
    'El plato no se ha enviado',
    'Quítalo de la cuenta, no hace falta anularlo.',
  ],
  quitar_descuento: [
    409,
    'Hay un descuento en la cuenta',
    'Quítalo antes de unir y vuelve a ponerlo después.',
  ],
  union_invalida: [409, 'Esas cuentas no se pueden unir', 'Elige cuentas abiertas del mismo tipo.'],
  area_sin_salida: [
    409,
    'Un área no tiene dónde recibir el pedido',
    'Asigna una impresora o una pantalla al área en el panel.',
  ],
  estado_anterior: [409, 'El pedido ya avanzó', 'Actualiza la pantalla para ver cómo va.'],
  comprobante_sin_firma: [
    409,
    'El comprobante todavía no se puede imprimir',
    'Espera a que se firme e imprímelo otra vez.',
  ],
  impresion_incierta: [
    409,
    'No sabemos si salió el papel',
    'Mira la impresora. Si no salió, vuelve a imprimir; si salió, confírmalo.',
  ],
  impresora_sin_respuesta: [
    502,
    'La impresora no respondió',
    'Revisa que esté encendida y conectada, o imprime en otra.',
  ],
  impresora_sin_papel: [
    502,
    'La impresora no tiene papel',
    'Pon un rollo nuevo y reintenta, o imprime en otra.',
  ],
  impresora_abierta: [
    502,
    'La impresora está abierta',
    'Cierra la tapa y reintenta, o imprime en otra.',
  ],
  nodo_reiniciado: [502, 'La computadora se apagó antes de imprimir', 'Reintenta la impresión.'],
} as const satisfies Record<string, readonly [number, string, string]>;

export type Codigo = keyof typeof ERRORES;

export class ErrorDelNodo extends Error {
  codigo: Codigo;
  estado: number;
  detalle: string;
  extra: Objeto;

  constructor(codigo: Codigo, extra: Objeto = {}, detalle?: string) {
    super(codigo);
    this.codigo = codigo;
    this.estado = ERRORES[codigo][0];
    this.detalle = detalle ?? ERRORES[codigo][2];
    this.extra = extra;
  }

  problema(): Objeto {
    return {
      type: 'about:blank',
      title: ERRORES[this.codigo][1],
      status: this.estado,
      codigo: this.codigo,
      detalle: this.detalle,
      ...this.extra,
    };
  }
}

export const detalleDeImpresion = (codigo: Codigo, impresora: string): string =>
  `No se pudo imprimir en ${impresora}. ${ERRORES[codigo][1]}. ${ERRORES[codigo][2]}`;

export const invalido = (campo: string): ErrorDelNodo =>
  new ErrorDelNodo('datos_invalidos', { campos: { [campo]: 'Falta o no es correcto.' } });

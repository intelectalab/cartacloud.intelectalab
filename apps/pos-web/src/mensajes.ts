import { ErrorDelPos, type CodigoDeError } from './datos/error-del-pos';
import { FallaDelNodo } from './nodo/cliente';
import { FallaDelServidor } from './sincronizacion/api';

const MENSAJES: Record<CodigoDeError, string> = {
  sin_equipo: 'Este equipo todavía no tiene los datos del local. Conéctalo a internet.',
  sin_permiso: 'Tu rol no permite hacer esto. Pídeselo a quien supervisa.',
  sin_turno: 'Abre el turno de caja para empezar a vender.',
  turno_ya_abierto: 'Esta caja ya tiene un turno abierto.',
  turno_ya_cerrado: 'Este turno ya se cerró.',
  monto_invalido: 'Revisa el monto: no puede estar vacío ni ser negativo.',
  causa_faltante: 'Escribe el motivo del movimiento.',
  motivo_faltante: 'Escribe el motivo.',
  venta_no_disponible: 'Esa venta ya está anulada o no se cobró en este equipo.',
  cortesia_sobre_tope: 'La cortesía pasa tu tope. Pide autorización.',
  quitar_descuento_de_linea: 'Quita el descuento del plato antes de invitar solo una parte.',
  ya_marcada: 'Ya quedó marcada hace un momento.',
  cuenta_no_disponible: 'Esa cuenta ya se cobró o se movió. Vuelve al plano y ábrela otra vez.',
  mesa_ocupada: 'Esa mesa ya tiene una cuenta. Elige una libre o une las mesas.',
  mesa_desconocida: 'Esa mesa ya no está en el plano. Elige otra.',
  producto_no_disponible: 'Ese plato ya no está en la carta.',
  producto_agotado: 'Ese plato está agotado. Elige otro.',
  producto_sin_precio: 'Ese plato no tiene precio aquí. Agrégalo en el panel.',
  opciones_invalidas: 'Elige las opciones obligatorias del plato.',
  cantidad_invalida: 'La cantidad mínima es 1. Para sacar el plato, usa Quitar.',
  division_invalida: 'Así no se puede dividir. Deja algo en cada cuenta y quita las bolsas.',
  union_invalida: 'Elige otra cuenta del mismo tipo para unirlas.',
  quitar_descuento: 'Quita el descuento de las cuentas antes de unirlas.',
  descuento_invalido: 'El descuento debe ser menor que el total.',
  descuento_sobre_tope: 'El descuento pasa tu tope. Pide autorización.',
  cuenta_vacia: 'Agrega un plato antes de cobrar.',
  total_en_cero: 'La cuenta quedó en cero. Quita el descuento para cobrarla.',
  pagos_no_cuadran: 'Los pagos no suman el total. Revisa los montos.',
  efectivo_insuficiente: 'El efectivo recibido no alcanza.',
  recibido_sin_efectivo: 'No hay un pago en efectivo. Quita el monto recibido.',
  forma_no_disponible: 'Esa forma de pago todavía no está disponible.',
  falta_cliente: 'Para la factura, escribe el RUC y la razón social.',
  documento_invalido: 'El número de documento no es correcto. Revísalo.',
  exige_documento: 'Por el monto, esta boleta necesita el documento del cliente.',
  afectaciones_mixtas:
    'Hay platos con y sin impuesto, así que no se puede dividir en partes iguales. Divide por plato.',
  sin_tasa: 'Falta el impuesto que rige hoy. Conecta el equipo a internet para descargarlo.',
  sin_serie: 'Esta caja no tiene una serie activa para ese comprobante. Revísalo en el panel.',
  reloj_desfasado:
    'La hora de este equipo no es correcta. Corrígela en Windows o Android para continuar. Las cuentas siguen guardadas.',
  reloj_retrocede:
    'La hora de este equipo es anterior al último comprobante. Corrígela para poder cobrar.',
  empresa_no_emite: 'El plan de la empresa no permite emitir ahora. Avisa a quien la administra.',
  forma_sin_declarar: 'Escribe cuánto hay en cada forma de pago, aunque sea cero.',
  usuario_desconocido: 'Esa persona ya no trabaja en este local.',
  pin_incorrecto: 'El PIN no es correcto. Inténtalo otra vez.',
  demasiados_intentos: 'Demasiados intentos. Espera unos minutos y vuelve a probar.',
  autorizacion_propia: 'No puedes autorizar lo que tú pides. Llama a otra persona.',
  autorizacion_invalida: 'Esa autorización es para otra operación. Pídela de nuevo.',
  sin_nodo: 'Este equipo no está conectado al programa del local. Conéctalo en Programa del local.',
  nodo_caido:
    'Se perdió la conexión con el programa del local. Revisa la computadora donde está instalado.',
  solo_en_caja: 'La cuenta se cobra en la caja.',
  pedido_sin_nodo:
    'Este pedido se abrió sin el programa del local, así que no llega a cocina. Avísales tú.',
  plato_enviado: 'Ese plato ya se envió a cocina. Para retirarlo, anúlalo.',
  nada_por_enviar: 'Todo ya se envió a cocina.',
  quitar_cortesia: 'Quita la cortesía de ese plato antes de cambiarlo.',
  cupon_no_sirve: 'Ese cupón no existe, ya venció o ya no tiene usos.',
  cupon_pide_cliente: 'Ese cupón es por cliente y todavía no se puede usar en este equipo.',
  tarjeta_sin_consulta:
    'Sin internet solo se aceptan tarjetas consultadas en este equipo en las últimas 24 horas.',
  tarjeta_no_disponible: 'Esa tarjeta está vencida, anulada o sin saldo.',
  tarjeta_sin_saldo: 'La tarjeta no tiene saldo suficiente.',
  necesita_internet: 'Para esto necesitas internet. Vuelve a intentarlo cuando regrese.',
  sin_impresora: 'No hay una impresora para comprobantes. Agrégala en el panel.',
};

export function mensajeDe(motivo: unknown): string {
  if (motivo instanceof ErrorDelPos) return MENSAJES[motivo.codigo];
  if (motivo instanceof FallaDelNodo) return motivo.detalle;
  if (motivo instanceof FallaDelServidor) return `${motivo.titulo}. ${motivo.detalle}`;
  return 'No se pudo guardar. Inténtalo otra vez; si sigue igual, reinicia el equipo.';
}

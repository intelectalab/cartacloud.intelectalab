export type CodigoDeError =
  | 'sin_equipo'
  | 'sin_permiso'
  | 'sin_turno'
  | 'turno_ya_abierto'
  | 'turno_ya_cerrado'
  | 'monto_invalido'
  | 'causa_faltante'
  | 'cuenta_no_disponible'
  | 'mesa_ocupada'
  | 'mesa_desconocida'
  | 'producto_no_disponible'
  | 'producto_agotado'
  | 'producto_sin_precio'
  | 'opciones_invalidas'
  | 'cantidad_invalida'
  | 'division_invalida'
  | 'union_invalida'
  | 'quitar_descuento'
  | 'descuento_invalido'
  | 'descuento_sobre_tope'
  | 'cuenta_vacia'
  | 'total_en_cero'
  | 'pagos_no_cuadran'
  | 'efectivo_insuficiente'
  | 'recibido_sin_efectivo'
  | 'forma_no_disponible'
  | 'falta_cliente'
  | 'documento_invalido'
  | 'exige_documento'
  | 'afectaciones_mixtas'
  | 'sin_tasa'
  | 'sin_serie'
  | 'reloj_desfasado'
  | 'reloj_retrocede'
  | 'empresa_no_emite'
  | 'forma_sin_declarar'
  | 'usuario_desconocido'
  | 'pin_incorrecto'
  | 'demasiados_intentos'
  | 'autorizacion_propia'
  | 'autorizacion_invalida';

export class ErrorDelPos extends Error {
  readonly codigo: CodigoDeError;
  readonly datos: Record<string, string | number>;

  constructor(codigo: CodigoDeError, datos: Record<string, string | number> = {}) {
    super(codigo);
    this.name = 'ErrorDelPos';
    this.codigo = codigo;
    this.datos = datos;
  }
}

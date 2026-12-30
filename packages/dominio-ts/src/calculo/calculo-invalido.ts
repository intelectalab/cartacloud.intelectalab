export type CodigoDeRechazo =
  | 'cantidad_invalida'
  | 'importe_negativo'
  | 'descuento_excede_importe'
  | 'tasa_invalida'
  | 'afectacion_desconocida'
  | 'sin_lineas'
  | 'partes_invalidas'
  | 'fuera_de_rango';

export class CalculoInvalido extends Error {
  readonly codigo: CodigoDeRechazo;

  constructor(codigo: CodigoDeRechazo) {
    super(codigo);
    this.name = 'CalculoInvalido';
    this.codigo = codigo;
  }
}

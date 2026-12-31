export type CodigoDeRechazo =
  | 'cantidad_invalida'
  | 'importe_negativo'
  | 'descuento_excede_importe'
  | 'tasa_invalida'
  | 'afectacion_desconocida'
  | 'sin_lineas'
  | 'partes_invalidas'
  | 'fuera_de_rango'
  | 'promocion_invalida'
  | 'puntos_invalidos';

export class CalculoInvalido extends Error {
  readonly codigo: CodigoDeRechazo;

  constructor(codigo: CodigoDeRechazo) {
    super(codigo);
    this.name = 'CalculoInvalido';
    this.codigo = codigo;
  }
}

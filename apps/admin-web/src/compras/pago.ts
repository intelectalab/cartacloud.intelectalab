import { useSesion } from '../estructura/sesion';
import type { Borrador, DefinicionDeCampo, Registro } from '../formulario/campos';
import { useConsultaSi } from '../insumos/consultas';
import { FORMAS_DE_PAGO, type CajaAbierta } from './tipos';

const FUERA_DE_CAJA = 'fuera';

export function useCajasAbiertas(local: string): readonly CajaAbierta[] {
  const { capacidades } = useSesion();
  const consulta = useConsultaSi<{ datos: CajaAbierta[] }>(
    capacidades.has('caja.movimiento'),
    'cajasParaPagar',
    { local_id: local },
  );
  return consulta.tipo === 'lista' ? (consulta.datos?.datos ?? []) : [];
}

export function camposDePago(
  borrador: Borrador,
  cajas: readonly CajaAbierta[],
): readonly DefinicionDeCampo[] {
  const conCaja = borrador['forma'] === 'efectivo' && cajas.length > 0;
  return [
    {
      clave: 'forma',
      etiqueta: 'Cómo pagaste',
      tipo: 'lista',
      opciones: FORMAS_DE_PAGO,
      obligatorio: true,
      mitad: true,
    },
    {
      clave: 'referencia',
      etiqueta: 'Número de operación',
      tipo: 'texto',
      maximo: 80,
      mitad: true,
    },
    ...(conCaja
      ? [
          {
            clave: 'turno_id',
            etiqueta: 'De dónde salió el efectivo',
            tipo: 'lista',
            obligatorio: true,
            ayuda: 'Si salió de una caja, se anota como salida de dinero en su turno.',
            opciones: [
              { valor: FUERA_DE_CAJA, nombre: 'No salió de una caja' },
              ...cajas.map(({ turno_id, caja, abrio }) => ({
                valor: turno_id,
                nombre: abrio === null ? caja : `${caja}, turno de ${abrio}`,
              })),
            ],
          } as const,
        ]
      : []),
  ];
}

export function leerPago({ forma, referencia, turno_id: turno }: Registro): Registro {
  return {
    forma,
    referencia: referencia ?? null,
    turno_id: turno === undefined || turno === FUERA_DE_CAJA ? null : turno,
  };
}

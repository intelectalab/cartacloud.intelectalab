import {
  Hourglass,
  ListPlus,
  ListX,
  Timer,
  Trash2,
  WalletCards,
  type LucideIcon,
} from 'lucide-react';
import type { CSSProperties } from 'react';
import { useConsulta } from '../api/contexto';
import { SegunConsulta } from '../componentes/Estados';
import { Informacion } from '../componentes/Informacion';
import { Tarjeta } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { Cambio } from '../graficos/Cambio';
import { duracion, numero, porcentaje } from '../util/formato';
import { cambioEnPuntosBasicos, type ReporteDeImpacto } from './reportes';

const INDICADORES: Record<
  string,
  {
    nombre: string;
    mejorSiBaja: boolean;
    mide: string;
    icono: LucideIcon;
    formato: (valor: number) => string;
  }
> = {
  toma_de_pedido: {
    nombre: 'Tiempo de toma de pedido',
    mejorSiBaja: true,
    mide: 'Desde que se abre la mesa hasta que sale la primera comanda.',
    icono: Timer,
    formato: duracion,
  },
  errores_de_comanda: {
    nombre: 'Errores de comanda',
    mejorSiBaja: true,
    mide: 'Ítems enviados que se anularon por error de comanda, sobre todos los enviados.',
    icono: ListX,
    formato: porcentaje,
  },
  items_por_cuenta: {
    nombre: 'Ítems por cuenta',
    mejorSiBaja: false,
    mide: 'Productos que lleva cada cuenta en promedio.',
    icono: ListPlus,
    formato: numero,
  },
  cierre_de_caja: {
    nombre: 'Tiempo de cierre de caja',
    mejorSiBaja: true,
    mide: 'Desde que se declara el arqueo hasta que se cierra el turno.',
    icono: WalletCards,
    formato: duracion,
  },
  merma_de_almacen: {
    nombre: 'Merma de almacén',
    mejorSiBaja: true,
    mide: 'Merma de almacén sobre el costo de insumos de lo vendido.',
    icono: Trash2,
    formato: porcentaje,
  },
};

function avance({ estado, dias_de_base, dias_medidos }: ReporteDeImpacto): string | null {
  if (estado === 'comparable') return null;
  return estado === 'sin_ventas'
    ? 'La medición empieza con tu primera venta.'
    : `Vas en el día ${String(dias_medidos)} de ${String(dias_de_base)}. Después empieza la comparación.`;
}

export function Impacto() {
  const { local } = useFiltros();
  const consulta = useConsulta<ReporteDeImpacto>('impacto', { local_id: local });
  return (
    <Tarjeta
      titulo="Antes y ahora"
      explica="Se comparan tus primeros 30 días usando el sistema con los últimos 30. Los errores de comanda suelen subir al inicio porque antes nadie los contaba."
    >
      <SegunConsulta consulta={consulta} espera="Tu comparación aparecerá aquí">
        {(datos) => {
          const aviso = avance(datos);
          return (
            <>
              {aviso !== null && (
                <p className="mensaje" role="note">
                  <Hourglass size={20} aria-hidden />
                  {aviso}
                </p>
              )}
              <ul className="impacto">
                {datos.indicadores.map(({ clave, base, ahora }) => {
                  const indicador = INDICADORES[clave];
                  if (indicador === undefined) return null;
                  const { nombre, mejorSiBaja, mide, icono: Icono, formato } = indicador;
                  const mayor = Math.max(1, base ?? 0, ahora ?? 0);
                  const cambio =
                    base === null || ahora === null ? null : cambioEnPuntosBasicos(base, ahora);
                  return (
                    <li key={clave}>
                      <span className="impacto-icono">
                        <Icono size={19} aria-hidden />
                      </span>
                      <div className="impacto-nombre">
                        <h3>{nombre}</h3>
                        <Informacion sobre={nombre}>{mide}</Informacion>
                        {cambio === null ? (
                          <span>{mejorSiBaja ? 'Mejor si baja' : 'Mejor si sube'}</span>
                        ) : (
                          <span>
                            <Cambio
                              puntosBasicos={cambio}
                              mejorSiBaja={mejorSiBaja}
                              frente="frente a tus primeros 30 días"
                            />
                          </span>
                        )}
                      </div>
                      <dl className="impacto-barras">
                        {(
                          [
                            ['Primeros 30 días', base],
                            ['Ahora', ahora],
                          ] as const
                        ).map(([momento, valor], i) => (
                          <div key={momento}>
                            <dt>{momento}</dt>
                            <dd>
                              <span className="impacto-riel" aria-hidden>
                                {valor !== null && (
                                  <i
                                    className={i === 1 ? 'impacto-ahora' : undefined}
                                    style={
                                      {
                                        '--largo': `${((valor / mayor) * 100).toFixed(2)}%`,
                                      } as CSSProperties
                                    }
                                  />
                                )}
                              </span>
                              {valor === null ? (
                                <span className="sin-dato">Sin datos</span>
                              ) : (
                                <strong>{formato(valor)}</strong>
                              )}
                            </dd>
                          </div>
                        ))}
                      </dl>
                    </li>
                  );
                })}
              </ul>
            </>
          );
        }}
      </SegunConsulta>
    </Tarjeta>
  );
}

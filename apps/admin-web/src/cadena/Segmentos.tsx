import type { ReactNode } from 'react';
import { useSearchParams } from 'react-router';

const FILTROS = ['estado', 'momento', 'plantilla_id', 'con_saldo', 'activas', 'comparte'];

export interface Segmento {
  id: string;
  nombre: string;
  contenido: ReactNode;
}

export function Segmentos({
  nombre,
  parametro,
  segmentos,
}: {
  nombre: string;
  parametro: string;
  segmentos: readonly Segmento[];
}) {
  const [parametros, setParametros] = useSearchParams();
  const actual = segmentos.find(({ id }) => id === parametros.get(parametro)) ?? segmentos[0];
  if (actual === undefined) return null;
  return (
    <>
      {segmentos.length > 1 && (
        <div className="segmentos segmentos-de-cadena" role="group" aria-label={nombre}>
          {segmentos.map(({ id, nombre: texto }) => (
            <button
              key={id}
              type="button"
              aria-pressed={id === actual.id}
              onClick={() => {
                setParametros(
                  (anteriores) => {
                    anteriores.set(parametro, id);
                    for (const filtro of FILTROS) anteriores.delete(filtro);
                    return anteriores;
                  },
                  { replace: true, preventScrollReset: true },
                );
              }}
            >
              {texto}
            </button>
          ))}
        </div>
      )}
      <div key={actual.id}>{actual.contenido}</div>
    </>
  );
}

import { Coins, Split } from 'lucide-react';
import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { fechaCorta, soles } from '../util/formato';
import { NuevoReparto } from './NuevoReparto';
import { REGLAS, REPARTOS, type Liquidacion, type TipoDeReparto } from './tipos';

export function Repartos() {
  const { capacidades } = useSesion();
  const { local, desde, hasta } = useFiltros();
  const [parametros, setParametros] = useSearchParams();
  const [version, setVersion] = useState(0);
  const [abierto, setAbierto] = useState(false);
  const permitidos = (Object.keys(REPARTOS) as TipoDeReparto[]).filter((uno) =>
    capacidades.has(REPARTOS[uno].capacidad),
  );
  const tipo = permitidos.find((uno) => uno === parametros.get('reparto')) ?? permitidos[0];
  if (tipo === undefined) return null;

  return (
    <>
      {permitidos.length > 1 && (
        <div className="segmentos" role="group" aria-label="Qué se reparte">
          {permitidos.map((uno) => (
            <button
              key={uno}
              type="button"
              aria-pressed={uno === tipo}
              onClick={() => {
                setParametros(
                  (anteriores) => {
                    anteriores.set('reparto', uno);
                    return anteriores;
                  },
                  { replace: true, preventScrollReset: true },
                );
              }}
            >
              {REPARTOS[uno].nombre}
            </button>
          ))}
        </div>
      )}
      <TablaPorCursor<Liquidacion>
        key={tipo}
        nombre={tipo}
        ruta={tipo}
        parametros={{ local_id: local }}
        version={version}
        icono={Split}
        vacia="Tus repartos aparecerán aquí"
        sinBusqueda="Los más recientes van primero"
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/personal/${tipo}/${String(id)}`}
        columnas={[
          {
            id: 'periodo',
            titulo: 'Periodo',
            valor: (una) => `${fechaCorta(una.desde)} al ${fechaCorta(una.hasta)}`,
          },
          { id: 'local', titulo: 'Local', valor: (una) => una.local },
          { id: 'regla', titulo: 'Cómo se repartió', valor: ({ regla }) => REGLAS[regla] },
          {
            id: 'pozo',
            titulo: 'Repartido',
            numerica: true,
            valor: ({ pozo_cent }) => pozo_cent,
            celda: ({ pozo_cent }) => soles(pozo_cent),
          },
          { id: 'cerro', titulo: 'Lo cerró', valor: ({ cerro }) => cerro },
        ]}
        accionPrincipal={
          <Boton
            icono={Coins}
            variante="principal"
            motivo={local === null ? 'Elige un local arriba' : null}
            onClick={() => {
              setAbierto(true);
            }}
          >
            Repartir
          </Boton>
        }
      />
      {abierto && local !== null && (
        <NuevoReparto
          tipo={tipo}
          local={local}
          desde={desde}
          hasta={hasta}
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            setVersion((antes) => antes + 1);
          }}
        />
      )}
    </>
  );
}

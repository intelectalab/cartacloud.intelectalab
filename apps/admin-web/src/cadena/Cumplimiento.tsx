import { CalendarX, ListChecks } from 'lucide-react';
import { useSearchParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import { MOMENTOS, OPCIONES_DE_MOMENTO, type Cumplimiento as Reporte, type Momento } from './tipos';

const FILTRO = {
  id: 'momento',
  nombre: 'Tipo',
  opciones: OPCIONES_DE_MOMENTO,
  cumple: ({ momento }: { momento: Momento }, valor: string) => momento === valor,
};

const parte = ({ firmadas, esperadas }: Reporte['datos'][number]) =>
  esperadas === null || esperadas === 0 ? null : Math.round((firmadas / esperadas) * 100);

export function Cumplimiento() {
  const { local, desde, hasta } = useFiltros();
  const [parametros] = useSearchParams();
  const momento = OPCIONES_DE_MOMENTO.find(({ valor }) => valor === parametros.get('momento'));
  const consulta = useConsulta<Reporte>('cumplimientoDeListas', {
    local_id: local,
    desde,
    hasta,
    momento: momento?.valor,
  });
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  return (
    <div className="graficos-apilados">
      <TablaCompleta<Reporte['datos'][number]>
        nombre="cumplimiento por lista"
        consulta={consulta}
        filasDe={datos?.datos ?? []}
        filtros={[FILTRO]}
        icono={ListChecks}
        vacia="Tus listas de control aparecerán aquí"
        claveDe={({ plantilla_id }) => String(plantilla_id)}
        destinoDe={({ plantilla_id }) =>
          `/personal?ver=listas&de=listas&plantilla_id=${String(plantilla_id)}`
        }
        columnas={[
          { id: 'lista', titulo: 'Lista', valor: ({ lista }) => lista },
          { id: 'momento', titulo: 'Tipo', valor: (una) => MOMENTOS[una.momento] },
          {
            id: 'firmadas',
            titulo: 'Firmadas',
            numerica: true,
            valor: ({ firmadas }) => firmadas,
            celda: ({ firmadas, esperadas }) =>
              esperadas === null ? String(firmadas) : `${String(firmadas)} de ${String(esperadas)}`,
          },
          {
            id: 'cumplimiento',
            titulo: 'Cumplimiento',
            valor: parte,
            celda: (una) => {
              const avance = parte(una);
              return avance === null ? (
                '–'
              ) : (
                <span className="avance-de-lista">
                  <i aria-hidden>
                    <b style={{ width: `${String(avance)}%` }} />
                  </i>
                  {`${String(avance)} %`}
                </span>
              );
            },
          },
          {
            id: 'faltan',
            titulo: 'Faltan',
            numerica: true,
            valor: ({ faltan }) => faltan,
            celda: ({ faltan }) => (faltan === null ? '–' : String(faltan)),
          },
        ]}
      />
      <section>
        <h3>Sin firmar</h3>
        {datos !== null && datos.faltantes_en_total > datos.faltantes.length && (
          <p>{`Se muestran las ${String(datos.faltantes.length)} más recientes de ${String(datos.faltantes_en_total)}.`}</p>
        )}
        <TablaCompleta<Reporte['faltantes'][number]>
          nombre="listas sin firmar"
          consulta={consulta}
          filasDe={datos?.faltantes ?? []}
          icono={CalendarX}
          vacia="No falta ninguna lista en estas fechas"
          claveDe={({ dia, plantilla_id, local_id }) =>
            `${dia}-${String(plantilla_id)}-${String(local_id)}`
          }
          sinDetalle="Nadie firmó esta lista ese día"
          columnas={[
            {
              id: 'dia',
              titulo: 'Día',
              valor: ({ dia }) => dia,
              celda: ({ dia }) => fechaCorta(dia),
            },
            { id: 'lista', titulo: 'Lista', valor: ({ lista }) => lista },
            { id: 'momento', titulo: 'Tipo', valor: (una) => MOMENTOS[una.momento] },
            { id: 'local', titulo: 'Local', valor: (una) => una.local },
          ]}
        />
      </section>
    </div>
  );
}

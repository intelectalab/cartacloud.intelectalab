import { CircleCheck, Eye, TicketX, TrendingDown, TrendingUp, type LucideIcon } from 'lucide-react';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { soles } from '../util/formato';
import { AunNo } from './AunNo';
import { diaConNombre, type AvisoDeCifra, type Estado, type TipoDeAviso } from './tipos';

const PRESENTACION: Record<
  TipoDeAviso,
  { titulo: string; icono: LucideIcon; escribir: (valor: number) => string }
> = {
  venta_baja: { titulo: 'Vendiste menos de lo habitual', icono: TrendingDown, escribir: soles },
  venta_alta: { titulo: 'Vendiste más de lo habitual', icono: TrendingUp, escribir: soles },
  ticket_bajo: {
    titulo: 'Cada cuenta dejó menos de lo habitual',
    icono: TrendingDown,
    escribir: soles,
  },
  ticket_alto: {
    titulo: 'Cada cuenta dejó más de lo habitual',
    icono: TrendingUp,
    escribir: soles,
  },
  anulaciones_altas: {
    titulo: 'Hubo más anulaciones de lo habitual',
    icono: TicketX,
    escribir: String,
  },
};

function Avisos({ avisos, recargar }: { avisos: readonly AvisoDeCifra[]; recargar: () => void }) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const marcar = async (id: number) => {
    const hecho = await enviar(
      'crear',
      `${RUTAS.anomalias.ruta}/${String(id)}/vista`,
      {},
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho !== null) recargar();
  };
  if (avisos.length === 0) {
    return <Vacio icono={CircleCheck} titulo="Tus cifras están dentro de lo habitual" />;
  }
  return (
    <>
      <p className="pie-de-grafico">Una desviación es una pregunta, no una acusación.</p>
      <ul className="renglones">
        {avisos.map(({ id, tipo, dia, valor, habitual, vista }) => {
          const { titulo, icono: Icono, escribir } = PRESENTACION[tipo];
          return (
            <li key={id}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              <span>
                {titulo}
                <small>
                  {diaConNombre(dia)}: {escribir(valor)}. Lo habitual es {escribir(habitual)}.
                </small>
              </span>
              {vista ? (
                <span className="insignia insignia-bien">Revisado</span>
              ) : (
                <Boton
                  icono={Eye}
                  nombre={`Marcar como revisado: ${titulo}, ${diaConNombre(dia)}`}
                  motivo={enviando ? 'Guardando' : null}
                  onClick={() => {
                    void marcar(id);
                  }}
                >
                  Ya lo revisé
                </Boton>
              )}
            </li>
          );
        })}
      </ul>
    </>
  );
}

export function FueraDeLoHabitual({ local }: { local: string }) {
  const consulta = useConsulta<{ estado: Estado; datos: AvisoDeCifra[] }>('anomalias', {
    local_id: local,
  });
  return (
    <SegunConsulta
      consulta={consulta}
      icono={CircleCheck}
      espera="Las cifras que se salgan de lo habitual aparecerán aquí"
    >
      {({ estado, datos }) =>
        estado === 'listo' ? (
          <Avisos
            avisos={datos}
            recargar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
          />
        ) : (
          <AunNo estado={estado} />
        )
      }
    </SegunConsulta>
  );
}

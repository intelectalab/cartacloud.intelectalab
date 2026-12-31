import { UsersRound } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { SegunConsulta } from '../componentes/Estados';
import { useFiltros } from '../estructura/filtros';
import { enHora } from '../paginas/reportes';
import { AunNo } from '../pronostico/AunNo';
import { ElegirDia } from '../pronostico/ElegirDia';
import type { Dotacion as Sugerencia } from '../pronostico/tipos';
import { ElegirLocal } from './ElegirLocal';

const personas = (cantidad: number) =>
  `${String(cantidad)} ${cantidad === 1 ? 'persona' : 'personas'}`;

function Dia({ dias }: { dias: Sugerencia['dias'] }) {
  const [elegido, setElegido] = useState(dias[0]?.fecha ?? '');
  const dia = dias.find(({ fecha }) => fecha === elegido) ?? dias[0];
  if (dia === undefined) return null;
  return (
    <div className="graficos-apilados">
      <section>
        <ElegirDia dias={dias} elegido={dia.fecha} alElegir={setElegido} />
        <div className="tabla-marco">
          <table>
            <thead>
              <tr>
                <th scope="col">Hora</th>
                <th scope="col" className="numero">
                  Sugeridas
                </th>
                <th scope="col" className="numero">
                  Programadas
                </th>
              </tr>
            </thead>
            <tbody>
              {dia.franjas.map(({ hora, sugeridas, programadas }) => (
                <tr key={hora}>
                  <td>{enHora(hora)}</td>
                  <td className="numero" data-titulo="Sugeridas">
                    {personas(sugeridas)}
                  </td>
                  <td className="numero" data-titulo="Programadas">
                    {personas(programadas)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="pie-de-grafico">
          Es una referencia, no una orden. Sale de la venta esperada y de cuánta gente tuviste en
          horas parecidas.
        </p>
      </section>
    </div>
  );
}

function DelLocal({ local }: { local: string }) {
  const consulta = useConsulta<Sugerencia>('dotacion', { local_id: local });
  return (
    <SegunConsulta
      consulta={consulta}
      icono={UsersRound}
      espera="Cuántas personas conviene tener aparecerá aquí"
    >
      {({ estado, dias, dias_que_faltan: faltan }) =>
        estado === 'listo' ? <Dia dias={dias} /> : <AunNo estado={estado} faltan={faltan} />
      }
    </SegunConsulta>
  );
}

export function Dotacion() {
  const { local } = useFiltros();
  return local === null ? (
    <ElegirLocal para="ver cuántas personas conviene tener" />
  ) : (
    <DelLocal key={local} local={local} />
  );
}

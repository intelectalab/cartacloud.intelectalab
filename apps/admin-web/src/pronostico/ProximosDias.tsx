import { ChartSpline } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { SegunConsulta } from '../componentes/Estados';
import { Serie } from '../graficos/Serie';
import { VentaPorHora } from '../graficos/VentaPorHora';
import { enCuentas } from '../paginas/reportes';
import { fechaCorta, soles } from '../util/formato';
import { AunNo } from './AunNo';
import { ElegirDia } from './ElegirDia';
import { diaConNombre, type Pronostico, type VentaPrevista } from './tipos';

const enDetalle = ({ cuentas, feriado }: VentaPrevista) =>
  feriado === null ? enCuentas(cuentas) : `${enCuentas(cuentas)}. Feriado: ${feriado}`;

function Dias({ dias }: { dias: readonly VentaPrevista[] }) {
  const [elegido, setElegido] = useState(dias[0]?.fecha ?? '');
  const dia = dias.find(({ fecha }) => fecha === elegido) ?? dias[0];
  const sinComparar = dias.filter(({ feriado_sin_comparacion: sin }) => sin);
  return (
    <div className="graficos-apilados">
      <section>
        <h3>Venta que esperamos cada día</h3>
        <Serie
          nombre="Venta esperada por día"
          forma="columnas"
          puntos={dias.map((uno) => ({
            nombre: diaConNombre(uno.fecha),
            etiqueta: fechaCorta(uno.fecha).slice(0, 5),
            valor: uno.venta_neta_cent,
            texto: soles(uno.venta_neta_cent),
            detalle: enDetalle(uno),
          }))}
        />
        {sinComparar.map(({ fecha, feriado }) => (
          <p key={fecha} className="pie-de-grafico">
            {diaConNombre(fecha)} es feriado ({feriado}). Todavía no hay feriados parecidos para
            comparar, así que se calculó como un día normal.
          </p>
        ))}
      </section>
      {dia !== undefined && (
        <section>
          <h3>Por hora</h3>
          <ElegirDia dias={dias} elegido={dia.fecha} alElegir={setElegido} />
          <VentaPorHora horas={dia.franjas} />
        </section>
      )}
    </div>
  );
}

export function ProximosDias({ local }: { local: string }) {
  const consulta = useConsulta<Pronostico>('pronostico', { local_id: local });
  return (
    <SegunConsulta
      consulta={consulta}
      icono={ChartSpline}
      espera="La venta que esperamos aparecerá aquí"
    >
      {({ estado, dias, dias_que_faltan: faltan }) =>
        estado === 'listo' ? <Dias dias={dias} /> : <AunNo estado={estado} faltan={faltan} />
      }
    </SegunConsulta>
  );
}

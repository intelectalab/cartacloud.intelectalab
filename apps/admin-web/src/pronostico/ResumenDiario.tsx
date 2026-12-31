import { ChevronLeft, ChevronRight, Newspaper } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import { useFiltros } from '../estructura/filtros';
import { sumarDias } from '../util/fechas';
import { AunNo } from './AunNo';
import { diaConNombre, type ResumenDelDia } from './tipos';

export function ResumenDiario() {
  const { hasta } = useFiltros();
  const ayer = sumarDias(hasta, -1);
  const [dia, setDia] = useState(ayer);
  const consulta = useConsulta<ResumenDelDia>('resumenDiario', { dia });
  return (
    <>
      <div className="semana-barra">
        <Boton
          icono={ChevronLeft}
          nombre="Día anterior"
          onClick={() => {
            setDia(sumarDias(dia, -1));
          }}
        />
        <strong>{diaConNombre(dia)}</strong>
        <Boton
          icono={ChevronRight}
          nombre="Día siguiente"
          motivo={dia >= ayer ? 'El día de hoy todavía no termina' : null}
          onClick={() => {
            setDia(sumarDias(dia, 1));
          }}
        />
      </div>
      <SegunConsulta
        consulta={consulta}
        icono={Newspaper}
        espera="El resumen de cada día aparecerá aquí"
      >
        {({ estado, texto, redactado_por: autor }) =>
          estado === 'listo' ? (
            <>
              <p className="resumen-diario">{texto}</p>
              {autor === 'ia' && (
                <p className="pie-de-grafico">
                  Redactado con inteligencia artificial. Las cifras salen de tus ventas.
                </p>
              )}
            </>
          ) : (
            <AunNo estado={estado} />
          )
        }
      </SegunConsulta>
    </>
  );
}

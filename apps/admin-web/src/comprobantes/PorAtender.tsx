import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import {
  avanzar,
  cursorActual,
  INICIO,
  retroceder,
  type Recorrido,
} from '../componentes/tabla/paginas';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { ESTADOS, type Comprobante } from '../paginas/comprobantes';
import { fechaCorta, soles } from '../util/formato';

interface ComprobantePorAtender extends Comprobante {
  local: string | null;
  que_paso: string;
  que_hacer: string | null;
}

const POR_PAGINA = 5;

function Fila({ comprobante }: { comprobante: ComprobantePorAtender }) {
  const conFiltros = useConFiltros();
  const { id, numero, estado, local, emitido_en, importe_total_cent, que_paso, que_hacer } =
    comprobante;
  const { nombre, tono, icono: Icono } = ESTADOS[estado];
  return (
    <li>
      <Link to={conFiltros(`/caja/comprobantes/${id}`)}>
        <span className={`por-atender-icono insignia-${tono}`}>
          <Icono size={19} aria-hidden />
        </span>
        <span className="por-atender-cual">
          <strong>{numero}</strong>
          <small>
            {nombre} · {soles(importe_total_cent)}
          </small>
        </span>
        <span className="por-atender-que">
          {que_hacer ?? 'Solo espera: no tienes que hacer nada.'}
          <small>{que_paso}</small>
        </span>
        <small className="por-atender-donde">
          {local}
          <br />
          {fechaCorta(emitido_en)}
        </small>
        <ChevronRight size={18} aria-hidden />
      </Link>
    </li>
  );
}

export function PorAtender() {
  const { local, desde, hasta } = useFiltros();
  const parametros = { local_id: local, desde, hasta };
  const lista = JSON.stringify(parametros);
  const [lugar, setLugar] = useState<{ de: string; recorrido: Recorrido }>({
    de: lista,
    recorrido: INICIO,
  });
  const camino = lugar.de === lista ? lugar.recorrido : INICIO;
  const tramo = { cursor: cursorActual(camino), limite: POR_PAGINA };
  const consulta = usePeticion(
    'comprobantesPorAtender',
    JSON.stringify([lista, tramo]),
    (cliente, senal) =>
      cliente.listar<ComprobantePorAtender>(
        RUTAS.comprobantesPorAtender.ruta,
        parametros,
        tramo,
        senal,
      ),
  );
  return (
    <Tarjeta
      titulo="Necesitan atención"
      explica="Rechazados y sin respuesta de cualquier fecha, y observados del periodo elegido. La caja sigue vendiendo."
    >
      <SegunConsulta consulta={consulta} espera="Los comprobantes por atender aparecerán aquí">
        {({ datos, siguienteCursor }) =>
          datos.length === 0 ? (
            <p>No hay comprobantes por atender.</p>
          ) : (
            <>
              <ul className="por-atender">
                {datos.map((comprobante) => (
                  <Fila key={comprobante.id} comprobante={comprobante} />
                ))}
              </ul>
              {(camino.length > 1 || siguienteCursor !== null) && (
                <div className="fila-de-botones">
                  <Boton
                    icono={ChevronLeft}
                    motivo={camino.length > 1 ? null : 'Estás en la primera página'}
                    onClick={() => {
                      setLugar({ de: lista, recorrido: retroceder(camino) });
                    }}
                  >
                    Anteriores
                  </Boton>
                  <Boton
                    icono={ChevronRight}
                    motivo={siguienteCursor === null ? 'No hay más por atender' : null}
                    onClick={() => {
                      if (siguienteCursor !== null) {
                        setLugar({ de: lista, recorrido: avanzar(camino, siguienteCursor) });
                      }
                    }}
                  >
                    Siguientes
                  </Boton>
                </div>
              )}
            </>
          )
        }
      </SegunConsulta>
    </Tarjeta>
  );
}

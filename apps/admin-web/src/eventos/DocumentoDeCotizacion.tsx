import { Printer } from 'lucide-react';
import { useParams } from 'react-router';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import { Volver } from '../estructura/Volver';
import { useMarca } from '../marca/contexto';
import { fechaCorta, numero, soles } from '../util/formato';
import { nombreDelCargo, type Cargo, type Estado, type Linea } from './tipos';

interface Documento {
  codigo: string;
  estado: Estado;
  empresa: { nombre: string; razon_social: string; ruc: string };
  local: { nombre: string; direccion: string };
  cliente_nombre: string;
  tipo_evento: string;
  personas: number;
  fecha_evento: string;
  duracion_horas: number;
  ambiente: string | null;
  vigente_hasta: string;
  lineas: Linea[];
  cargos: Cargo[];
  total_cent: number;
  adelantado_cent: number;
  saldo_cent: number;
  pie: string | null;
}

function Hoja({ documento }: { documento: Documento }) {
  const { marca } = useMarca();
  const { empresa, local } = documento;
  return (
    <article className="hoja" aria-label={`Cotización ${documento.codigo}`}>
      <header className="hoja-cabeza">
        <div>
          <img src={marca.logoClaro} alt={empresa.nombre} />
          <p>
            {empresa.razon_social}
            <br />
            RUC {empresa.ruc}
            <br />
            {local.nombre}, {local.direccion}
          </p>
        </div>
        <div className="hoja-codigo">
          <h2>Cotización</h2>
          <strong>{documento.codigo}</strong>
          {documento.estado === 'borrador' && <span>Borrador</span>}
          {documento.estado === 'cancelada' && <span>Cancelada</span>}
        </div>
      </header>
      <dl className="hoja-datos">
        <div>
          <dt>Para</dt>
          <dd>{documento.cliente_nombre}</dd>
        </div>
        <div>
          <dt>Evento</dt>
          <dd>{documento.tipo_evento}</dd>
        </div>
        <div>
          <dt>Fecha</dt>
          <dd>{fechaCorta(documento.fecha_evento)}</dd>
        </div>
        <div>
          <dt>Personas</dt>
          <dd>{documento.personas}</dd>
        </div>
        {documento.ambiente !== null && (
          <div>
            <dt>Ambiente</dt>
            <dd>{documento.ambiente}</dd>
          </div>
        )}
        <div>
          <dt>Válida hasta</dt>
          <dd>{fechaCorta(documento.vigente_hasta)}</dd>
        </div>
      </dl>
      <table>
        <thead>
          <tr>
            <th scope="col">Detalle</th>
            <th scope="col">Cantidad</th>
            <th scope="col">Precio</th>
            <th scope="col">Importe</th>
          </tr>
        </thead>
        <tbody>
          {documento.lineas.map((linea) => (
            <tr key={`plato-${String(linea.id)}`}>
              <td>{linea.descripcion}</td>
              <td>{numero(linea.cantidad_mil)}</td>
              <td>{soles(linea.precio_unit_cent)}</td>
              <td>{soles(linea.total_cent)}</td>
            </tr>
          ))}
          {documento.cargos.map((cargo) => (
            <tr key={`cargo-${String(cargo.id)}`}>
              <td>{nombreDelCargo(cargo)}</td>
              <td />
              <td />
              <td>{soles(cargo.monto_cent)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          <tr>
            <th scope="row" colSpan={3}>
              Total, con impuestos incluidos
            </th>
            <td>{soles(documento.total_cent)}</td>
          </tr>
          {documento.adelantado_cent > 0 && (
            <>
              <tr>
                <th scope="row" colSpan={3}>
                  Adelanto recibido
                </th>
                <td>{soles(documento.adelantado_cent)}</td>
              </tr>
              <tr>
                <th scope="row" colSpan={3}>
                  Saldo
                </th>
                <td>{soles(documento.saldo_cent)}</td>
              </tr>
            </>
          )}
        </tfoot>
      </table>
      {documento.pie !== null && <footer>{documento.pie}</footer>}
    </article>
  );
}

export function DocumentoDeCotizacion() {
  const { id = '' } = useParams();
  const ruta = `${RUTAS.cotizaciones.ruta}/${encodeURIComponent(id)}/documento`;
  const consulta = usePeticion('cotizaciones', ruta, (cliente, senal) =>
    cliente.leer<Documento>(ruta, {}, senal),
  );
  return (
    <Volver destino={`/eventos/cotizaciones/${encodeURIComponent(id)}`} nombre="Cotización">
      <SegunConsulta consulta={consulta} espera="Tu cotización aparecerá aquí">
        {(documento) => (
          <>
            <div className="hoja-acciones">
              <Boton
                icono={Printer}
                variante="principal"
                onClick={() => {
                  window.print();
                }}
              >
                Imprimir o guardar en PDF
              </Boton>
            </div>
            <Hoja documento={documento} />
          </>
        )}
      </SegunConsulta>
    </Volver>
  );
}

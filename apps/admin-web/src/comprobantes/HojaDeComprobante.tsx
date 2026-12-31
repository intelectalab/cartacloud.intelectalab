import { Printer } from 'lucide-react';
import { useParams } from 'react-router';
import { CodigoQr } from '../acceso/CodigoQr';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import { Volver } from '../estructura/Volver';
import { useMarca } from '../marca/contexto';
import { TIPOS } from '../paginas/comprobantes';
import { fechaCorta, numero, soles } from '../util/formato';
import type { ComprobanteCompleto } from './tipos';

const importeDe = ({ valor_venta_cent, igv_cent }: ComprobanteCompleto['lineas'][number]): number =>
  valor_venta_cent + igv_cent;

function Hoja({ datos }: { datos: ComprobanteCompleto }) {
  const { marca } = useMarca();
  const { emisor } = datos;
  const nombre = `${TIPOS[datos.tipo]} electrónica`;
  const totales = [
    { nombre: 'Gravado', valor: datos.total_gravado_cent },
    { nombre: 'Exonerado', valor: datos.total_exonerado_cent },
    { nombre: 'Inafecto', valor: datos.total_inafecto_cent },
    { nombre: 'IGV', valor: datos.total_igv_cent },
    { nombre: 'Bolsas (ICBPER)', valor: datos.total_icbper_cent },
    { nombre: 'Recargo al consumo', valor: datos.total_recargo_cent },
  ].filter(({ valor }) => valor > 0);
  return (
    <article className="hoja" aria-label={`${TIPOS[datos.tipo]} ${datos.numero}`}>
      <header className="hoja-cabeza">
        <div>
          <img src={marca.logoClaro} alt={emisor.nombre_comercial ?? emisor.razon_social} />
          <p>
            {emisor.razon_social}
            <br />
            RUC {emisor.ruc}
            {emisor.direccion !== null && (
              <>
                <br />
                {emisor.direccion}
              </>
            )}
          </p>
        </div>
        <div className="hoja-codigo">
          <h2>{nombre}</h2>
          <strong>{datos.numero}</strong>
          {datos.estado === 'rechazado' && <span>Rechazada por SUNAT</span>}
          {datos.estado === 'baja' && <span>De baja</span>}
          {datos.estado === 'emitido' && <span>Por enviar a SUNAT</span>}
        </div>
      </header>
      <dl className="hoja-datos">
        <div>
          <dt>Fecha de emisión</dt>
          <dd>{fechaCorta(datos.emitido_en)}</dd>
        </div>
        <div>
          <dt>Cliente</dt>
          <dd>{datos.cliente_nombre ?? 'Sin identificar'}</dd>
        </div>
        {datos.cliente_num_doc !== null && (
          <div>
            <dt>{datos.cliente_tipo_doc === '6' ? 'RUC' : 'Documento'}</dt>
            <dd>{datos.cliente_num_doc}</dd>
          </div>
        )}
        {datos.cliente_direccion !== null && (
          <div>
            <dt>Dirección</dt>
            <dd>{datos.cliente_direccion}</dd>
          </div>
        )}
        {datos.modifica !== null && (
          <div>
            <dt>Corrige a</dt>
            <dd>
              {TIPOS[datos.modifica.tipo]} {datos.modifica.numero}
            </dd>
          </div>
        )}
        {datos.motivo_nota !== null && (
          <div>
            <dt>Motivo</dt>
            <dd>{datos.motivo_nota}</dd>
          </div>
        )}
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
          {datos.lineas.map((linea) => (
            <tr key={linea.orden}>
              <td>{linea.descripcion}</td>
              <td>{numero(linea.cantidad_mil)}</td>
              <td>{soles(linea.precio_unit_cent)}</td>
              <td>{soles(importeDe(linea))}</td>
            </tr>
          ))}
        </tbody>
        <tfoot>
          {totales.map(({ nombre: concepto, valor }) => (
            <tr key={concepto}>
              <th scope="row" colSpan={3}>
                {concepto}
              </th>
              <td>{soles(valor)}</td>
            </tr>
          ))}
          <tr>
            <th scope="row" colSpan={3}>
              Importe total
            </th>
            <td>{soles(datos.importe_total_cent)}</td>
          </tr>
        </tfoot>
      </table>
      <footer className="hoja-qr">
        <CodigoQr texto={datos.qr} nombre="Código QR del comprobante" correccion="quartile" />
        <p>
          Representación impresa de la {nombre.toLowerCase()}.
          {datos.valor_resumen !== null && (
            <>
              <br />
              Valor resumen: {datos.valor_resumen}
            </>
          )}
        </p>
      </footer>
    </article>
  );
}

export function HojaDeComprobante() {
  const { id = '' } = useParams();
  const consulta = useConsulta<ComprobanteCompleto>('comprobantes', {}, id);
  return (
    <Volver destino={`/caja/comprobantes/${encodeURIComponent(id)}`} nombre="Comprobante">
      <SegunConsulta consulta={consulta} espera="El comprobante aparecerá aquí">
        {(datos) => (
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
            <Hoja datos={datos} />
          </>
        )}
      </SegunConsulta>
    </Volver>
  );
}

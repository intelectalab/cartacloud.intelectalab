import { CircleAlert, FileCheck2, FileCode2, Printer, Send } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { comoProblema, useApi, useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { guardarArchivo } from '../componentes/Descargar';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { AccionesDeComprobante } from '../comprobantes/AccionesDeComprobante';
import { BAJAS, RESULTADOS, type ComprobanteCompleto, type Enlace } from '../comprobantes/tipos';
import { fechaCorta, numero, soles } from '../util/formato';
import { EstadoDeComprobante, TIPOS } from './comprobantes';

function Archivos({ datos }: { datos: ComprobanteCompleto }) {
  const { cliente } = useApi();
  const avisar = useAvisar();
  const [bajando, setBajando] = useState(false);
  const ruta = `${RUTAS.comprobantes.ruta}/${encodeURIComponent(datos.id)}`;
  const bajar = async (cual: 'xml' | 'constancia') => {
    setBajando(true);
    try {
      const { nombre, contenido } = await cliente.leer<{ nombre: string; contenido: string }>(
        `${ruta}/${cual}`,
      );
      guardarArchivo(new Blob([contenido], { type: 'application/xml' }), nombre);
    } catch (motivo) {
      avisar('mal', comoProblema(motivo).detalle);
    } finally {
      setBajando(false);
    }
  };
  const boton = (cual: 'xml' | 'constancia', tiene: boolean) => (
    <Boton
      icono={cual === 'xml' ? FileCode2 : FileCheck2}
      motivo={bajando ? 'Preparando' : tiene ? null : 'Todavía no existe'}
      onClick={() => {
        void bajar(cual);
      }}
    >
      {cual === 'xml' ? 'XML' : 'Constancia'}
    </Boton>
  );
  return (
    <>
      <Link
        className="boton boton-secundario"
        to={`/caja/comprobantes/${encodeURIComponent(datos.id)}/hoja`}
      >
        <Printer size={17} aria-hidden />
        Ver para imprimir
      </Link>
      {boton('xml', datos.tiene_xml)}
      {boton('constancia', datos.tiene_constancia)}
    </>
  );
}

function Envios({ datos }: { datos: ComprobanteCompleto }) {
  const { baja, resumen } = datos;
  return (
    <Tarjeta titulo="Envío a SUNAT" explica="Cada intento queda guardado con su respuesta.">
      <ul className="renglones">
        <li>
          <span className="renglon-icono">
            <CircleAlert size={19} aria-hidden />
          </span>
          <span className="recortado">
            {datos.que_paso}
            {datos.que_hacer !== null && <small>{datos.que_hacer}</small>}
          </span>
        </li>
        {baja !== null && (
          <li>
            <span className="recortado">
              Baja: {BAJAS[baja.estado] ?? baja.estado}
              <small>
                {[baja.motivo, baja.pedida_por, fechaCorta(baja.pedida_en), baja.mensaje]
                  .filter((parte) => parte !== null)
                  .join(' · ')}
              </small>
            </span>
          </li>
        )}
        {resumen !== null && (
          <li>
            <span className="recortado">
              Resumen de boletas
              <small>{resumen.numero}</small>
            </span>
          </li>
        )}
        {datos.envios.map((envio) => (
          <li key={envio.intento}>
            <span className="recortado">
              {RESULTADOS[envio.resultado]}
              <small>
                {[
                  fechaCorta(envio.enviado_en),
                  envio.codigo_sunat === null ? null : `Código ${envio.codigo_sunat}`,
                  envio.mensaje,
                ]
                  .filter((parte) => parte !== null)
                  .join(' · ')}
              </small>
            </span>
          </li>
        ))}
      </ul>
      {datos.envios.length === 0 && <Vacio icono={Send} titulo="Sin envíos todavía" />}
    </Tarjeta>
  );
}

function Relacionados({ datos }: { datos: ComprobanteCompleto }) {
  const enlaces: { nombre: string; enlace: Enlace }[] = [
    ...(datos.modifica === null ? [] : [{ nombre: 'Corrige a', enlace: datos.modifica }]),
    ...(datos.reemplaza_a === null ? [] : [{ nombre: 'Reemplaza a', enlace: datos.reemplaza_a }]),
    ...datos.notas.map((enlace) => ({ nombre: 'Corregido por', enlace })),
  ];
  if (enlaces.length === 0) return null;
  return (
    <Tarjeta titulo="Relacionados">
      <ul className="renglones">
        {enlaces.map(({ nombre, enlace }) => (
          <li key={enlace.id}>
            <span className="recortado">
              <Link to={`/caja/comprobantes/${encodeURIComponent(enlace.id)}`}>
                {TIPOS[enlace.tipo]} {enlace.numero}
              </Link>
              <small>
                {nombre} · {soles(enlace.importe_total_cent)}
              </small>
            </span>
            <EstadoDeComprobante estado={enlace.estado} />
          </li>
        ))}
      </ul>
    </Tarjeta>
  );
}

function Ficha({ datos, recargar }: { datos: ComprobanteCompleto; recargar: () => void }) {
  return (
    <>
      <Detalle
        titulo={`${TIPOS[datos.tipo]} ${datos.numero}`}
        estado={<EstadoDeComprobante estado={datos.estado} />}
        datos={[
          { nombre: 'Emitido', valor: fechaCorta(datos.emitido_en) },
          { nombre: 'Local', valor: datos.local ?? 'Sin dato' },
          {
            nombre: 'Cliente',
            valor:
              [datos.cliente_nombre, datos.cliente_num_doc]
                .filter((parte) => parte !== null)
                .join(', ') || 'Sin identificar',
          },
          ...(datos.motivo_nota === null ? [] : [{ nombre: 'Motivo', valor: datos.motivo_nota }]),
          { nombre: 'Gravado', valor: soles(datos.total_gravado_cent) },
          { nombre: 'Exonerado', valor: soles(datos.total_exonerado_cent) },
          { nombre: 'IGV', valor: soles(datos.total_igv_cent) },
          { nombre: 'Bolsas (ICBPER)', valor: soles(datos.total_icbper_cent) },
          { nombre: 'Recargo al consumo', valor: soles(datos.total_recargo_cent) },
          { nombre: 'Importe total', valor: soles(datos.importe_total_cent) },
        ]}
        acciones={<Archivos datos={datos} />}
      >
        <AccionesDeComprobante datos={datos} recargar={recargar} />
      </Detalle>
      <div className="bloques">
        <Envios datos={datos} />
        <Relacionados datos={datos} />
        <Tarjeta titulo="Lo que se vendió">
          <ul className="renglones">
            {datos.lineas.map((linea) => (
              <li key={linea.orden}>
                <span className="recortado">
                  {linea.descripcion}
                  <small>
                    {numero(linea.cantidad_mil)} × {soles(linea.precio_unit_cent)}
                  </small>
                </span>
                <span className="renglon-valor">
                  {soles(linea.valor_venta_cent + linea.igv_cent)}
                </span>
              </li>
            ))}
          </ul>
        </Tarjeta>
      </div>
    </>
  );
}

export function DetalleDeComprobante() {
  const { id = '' } = useParams();
  const consulta = useConsulta<ComprobanteCompleto>('comprobantes', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="El comprobante aparecerá aquí">
      {(datos) => (
        <Ficha
          key={datos.id}
          datos={datos}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

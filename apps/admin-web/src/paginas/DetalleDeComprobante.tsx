import { FileCode2, FileText } from 'lucide-react';
import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { esDireccionSegura } from '../util/enlaces';
import { fechaCorta, soles } from '../util/formato';
import { EstadoDeComprobante, TIPOS, type Comprobante } from './comprobantes';

export function DetalleDeComprobante() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Comprobante>('comprobantes', {}, id);
  return (
    <SegunConsulta
      consulta={consulta}
      espera="El comprobante aparecerá aquí"
      explica="Tal como se emitió, con sus importes y sus archivos."
    >
      {(datos) => (
        <Detalle
          titulo={`${TIPOS[datos.tipo]} ${datos.numero}`}
          estado={<EstadoDeComprobante estado={datos.estado} />}
          datos={[
            { nombre: 'Emitido', valor: fechaCorta(datos.emitido_en) },
            { nombre: 'Gravado', valor: soles(datos.total_gravado_cent) },
            { nombre: 'IGV', valor: soles(datos.total_igv_cent) },
            { nombre: 'Bolsas (ICBPER)', valor: soles(datos.total_icbper_cent) },
            { nombre: 'Recargo al consumo', valor: soles(datos.total_recargo_cent) },
            { nombre: 'Importe total', valor: soles(datos.importe_total_cent) },
          ]}
          acciones={[
            { nombre: 'PDF', direccion: datos.pdf_url, icono: FileText },
            { nombre: 'XML', direccion: datos.xml_url, icono: FileCode2 },
          ].map(
            ({ nombre, direccion, icono: Icono }) =>
              direccion !== null &&
              esDireccionSegura(direccion) && (
                <a
                  key={nombre}
                  className="boton boton-secundario"
                  href={direccion}
                  target="_blank"
                  rel="noreferrer"
                >
                  <Icono size={17} aria-hidden />
                  {nombre}
                </a>
              ),
          )}
        />
      )}
    </SegunConsulta>
  );
}

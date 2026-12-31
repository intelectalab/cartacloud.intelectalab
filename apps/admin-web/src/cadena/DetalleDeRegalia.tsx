import { Ban } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useConFiltros } from '../estructura/filtros';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import type { RegaliaCompleta } from './tipos';

type Concepto = RegaliaCompleta['factura']['conceptos'][number];

export function DetalleDeRegalia() {
  const { id = '' } = useParams();
  const consulta = useConsulta<RegaliaCompleta>('regalias', {}, id);
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const [anulando, setAnulando] = useState(false);
  return (
    <SegunConsulta consulta={consulta} espera="La regalía aparecerá aquí">
      {(regalia) => (
        <>
          <Detalle
            titulo={`Regalía del ${fechaCorta(regalia.desde)} al ${fechaCorta(regalia.hasta)}`}
            estado={regalia.anulada_en === null ? undefined : 'anulada'}
            datos={[
              {
                nombre: 'Franquicia',
                valor: (
                  <Link to={conFiltros(`/red/franquicias/${String(regalia.franquicia_id)}`)}>
                    {regalia.franquicia}
                  </Link>
                ),
              },
              { nombre: 'Venta neta', valor: soles(regalia.venta_neta_cent) },
              { nombre: 'Total sin IGV', valor: soles(regalia.total_cent) },
              { nombre: 'Preparada', valor: fechaCorta(regalia.preparada_en) },
              ...(regalia.anulada_en === null
                ? []
                : [
                    { nombre: 'Anulada', valor: fechaCorta(regalia.anulada_en) },
                    { nombre: 'Motivo', valor: regalia.anulada_motivo ?? 'Sin dato' },
                  ]),
            ]}
            acciones={
              regalia.anulada_en === null && (
                <Boton
                  icono={Ban}
                  motivo={regalia.facturada ? 'Ya tiene factura' : null}
                  onClick={() => {
                    setAnulando(true);
                  }}
                >
                  Anular
                </Boton>
              )
            }
          />
          <Detalle
            titulo="Datos para la factura"
            estado={regalia.factura.emitida ? 'Emitida' : 'Sin emitir'}
            datos={[
              { nombre: 'Cliente', valor: regalia.factura.razon_social },
              { nombre: 'RUC', valor: regalia.factura.ruc },
            ]}
          >
            <TablaCompleta<Concepto>
              nombre="conceptos de la factura"
              consulta={consulta}
              filasDe={regalia.factura.conceptos}
              vacia="No hay nada que facturar"
              claveDe={({ descripcion }) => descripcion}
              sinDetalle="Esta fila ya muestra todo su detalle"
              columnas={[
                { id: 'concepto', titulo: 'Concepto', valor: ({ descripcion }) => descripcion },
                {
                  id: 'porcentaje',
                  titulo: 'Porcentaje',
                  numerica: true,
                  valor: ({ porcentaje_bp }) => porcentaje_bp,
                  celda: ({ porcentaje_bp }) => porcentaje(porcentaje_bp),
                },
                {
                  id: 'valor',
                  titulo: 'Valor sin IGV',
                  numerica: true,
                  valor: ({ valor_cent }) => valor_cent,
                  celda: ({ valor_cent }) => soles(valor_cent),
                },
              ]}
            />
          </Detalle>
          {anulando && (
            <ConfirmarConMotivo
              titulo="Anular la regalía"
              aceptar="Anular"
              ruta={`${RUTAS.regalias.ruta}/${id}/anulacion`}
              alCerrar={() => {
                setAnulando(false);
              }}
              alTerminar={() => {
                avisar('bien', 'La regalía quedó anulada.');
                setAnulando(false);
                if (consulta.tipo === 'lista') consulta.recargar();
              }}
            >
              Después podrás preparar otra vez ese mes.
            </ConfirmarConMotivo>
          )}
        </>
      )}
    </SegunConsulta>
  );
}

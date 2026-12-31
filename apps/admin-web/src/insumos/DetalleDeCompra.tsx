import { TrendingUp } from 'lucide-react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { conUnidad } from './cantidades';
import {
  COMPROBANTES_DE_COMPRA,
  nombreDeOpcion,
  type AlertaDePrecio,
  type DetalleDeUnaCompra,
} from './tipos';

function Alertas({ alertas }: { alertas: readonly AlertaDePrecio[] }) {
  const conFiltros = useConFiltros();
  const { capacidades } = useSesion();
  return (
    <Tarjeta
      titulo="Precios que subieron"
      explica="Los platos se comparan con el precio de esta compra. Su margen real se calcula con el costo promedio."
    >
      <ul className="renglones">
        {alertas.map((alerta) => (
          <li key={alerta.insumo_id}>
            <span className="renglon-icono">
              <TrendingUp size={19} aria-hidden />
            </span>
            <div>
              <strong>
                {`${alerta.nombre} subió ${porcentaje(alerta.variacion_bp)} frente a tu compra anterior en este local`}
              </strong>
              <small>
                {`De ${soles(alerta.costo_anterior_cent)} a ${soles(alerta.costo_nuevo_cent)} por ${alerta.unidad_compra}`}
              </small>
              {alerta.platos.length > 0 && (
                <>
                  <small>Platos que dejan menos:</small>
                  <ul className="platos-afectados">
                    {alerta.platos.map((plato) => (
                      <li key={plato.producto_id}>
                        {capacidades.has('catalogo.editar') ? (
                          <Link to={conFiltros(`/carta/platos/${String(plato.producto_id)}`)}>
                            {plato.nombre}
                          </Link>
                        ) : (
                          plato.nombre
                        )}
                        {plato.margen_antes_bp !== null &&
                          plato.margen_despues_bp !== null &&
                          `: margen de ${porcentaje(plato.margen_antes_bp)} a ${porcentaje(plato.margen_despues_bp)}`}
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </div>
          </li>
        ))}
      </ul>
    </Tarjeta>
  );
}

export function DetalleDeCompra() {
  const { id = '' } = useParams();
  const conFiltros = useConFiltros();
  const consulta = useConsulta<DetalleDeUnaCompra>('recepciones', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(compra) => (
        <>
          <Detalle
            titulo={`Compra a ${compra.proveedor}`}
            datos={[
              { nombre: 'Recibida', valor: fechaCorta(compra.recibido_en) },
              {
                nombre: 'Comprobante',
                valor: nombreDeOpcion(COMPROBANTES_DE_COMPRA, compra.tipo_comprobante),
              },
              ...(compra.doc_proveedor === null
                ? []
                : [{ nombre: 'Número', valor: compra.doc_proveedor }]),
              { nombre: 'La recibió', valor: compra.recibido_por ?? 'Sin dato' },
              { nombre: 'Total', valor: soles(compra.total_cent) },
              ...(compra.orden == null
                ? []
                : [
                    {
                      nombre: 'Orden',
                      valor: (
                        <Link to={conFiltros(`/compras/ordenes/${String(compra.orden.id)}`)}>
                          {`Orden ${String(compra.orden.numero)}`}
                        </Link>
                      ),
                    },
                  ]),
              ...(compra.cuenta == null
                ? []
                : [
                    {
                      nombre: 'Pago',
                      valor: (
                        <Link to={conFiltros(`/compras/cuentas/${String(compra.cuenta.id)}`)}>
                          {compra.cuenta.saldo_cent === 0
                            ? 'Pagada'
                            : `Falta pagar ${soles(compra.cuenta.saldo_cent)}`}
                        </Link>
                      ),
                    },
                  ]),
            ]}
          />
          {compra.alertas.length > 0 && <Alertas alertas={compra.alertas} />}
          <Tarjeta titulo="Lo que llegó">
            <TablaCompleta
              nombre="insumos comprados"
              consulta={consulta}
              filasDe={compra.lineas}
              vacia="Esta compra no tiene insumos"
              claveDe={({ id: linea }) => String(linea)}
              destinoDe={({ insumo_id }) => `/insumos/lista/${String(insumo_id)}`}
              columnas={[
                { id: 'insumo', titulo: 'Insumo', valor: ({ nombre }) => nombre },
                {
                  id: 'cantidad',
                  titulo: 'Cantidad',
                  numerica: true,
                  valor: ({ cantidad_compra_mil }) => cantidad_compra_mil,
                  celda: ({ cantidad_compra_mil, unidad_compra }) =>
                    conUnidad(cantidad_compra_mil, unidad_compra),
                },
                {
                  id: 'precio',
                  titulo: 'Precio pagado',
                  numerica: true,
                  valor: ({ precio_unit_compra_cent }) => precio_unit_compra_cent,
                  celda: ({ precio_unit_compra_cent }) => soles(precio_unit_compra_cent),
                },
                {
                  id: 'igv',
                  titulo: 'IGV incluido',
                  numerica: true,
                  valor: ({ igv_unit_compra_cent }) => igv_unit_compra_cent,
                  celda: ({ igv_unit_compra_cent }) => soles(igv_unit_compra_cent),
                },
                {
                  id: 'costo',
                  titulo: 'Costo que cuenta',
                  numerica: true,
                  valor: ({ costo_unit_compra_cent }) => costo_unit_compra_cent,
                  celda: ({ costo_unit_compra_cent, unidad_compra }) =>
                    `${soles(costo_unit_compra_cent)} por ${unidad_compra}`,
                },
              ]}
            />
          </Tarjeta>
        </>
      )}
    </SegunConsulta>
  );
}

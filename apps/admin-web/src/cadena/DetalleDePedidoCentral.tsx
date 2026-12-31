import { Ban, PackageCheck, Truck } from 'lucide-react';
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
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { conUnidad, costoFino } from '../insumos/cantidades';
import { fechaCorta } from '../util/formato';
import { DespacharPedido } from './DespacharPedido';
import { RecibirPedido } from './RecibirPedido';
import { ESTADOS_DE_PEDIDO, type LineaDePedido, type PedidoCompleto } from './tipos';

const paso = (quien: string | null, cuando: string | null) =>
  cuando === null ? 'Todavía no' : `${quien ?? 'Sin dato'}, ${fechaCorta(cuando)}`;

const cantidad = (
  id: string,
  titulo: string,
  medida: 'pedido_mil' | 'despachado_mil' | 'recibido_mil',
) => ({
  id,
  titulo,
  numerica: true,
  valor: (linea: LineaDePedido) => linea[medida],
  celda: (linea: LineaDePedido) => {
    const valor = linea[medida];
    return valor === null ? '–' : conUnidad(valor, linea.unidad_consumo);
  },
});

export function DetalleDePedidoCentral() {
  const { id = '' } = useParams();
  const consulta = useConsulta<PedidoCompleto>('pedidosCentral', {}, id);
  const { capacidadesDeEmpresa } = useSesion();
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<'despachar' | 'recibir' | 'anular' | null>(null);
  const deCentral = capacidadesDeEmpresa.has('cocina_central.gestionar');
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="El pedido aparecerá aquí">
      {(pedido) => (
        <>
          <Detalle
            titulo={`Pedido N.º ${String(pedido.id)}`}
            estado={ESTADOS_DE_PEDIDO[pedido.estado]}
            datos={[
              { nombre: 'Para', valor: pedido.local },
              { nombre: 'Desde', valor: pedido.central },
              { nombre: 'Pidió', valor: paso(pedido.pidio, pedido.pedido_en) },
              ...(pedido.estado === 'anulado'
                ? [{ nombre: 'Por qué se anuló', valor: pedido.anulado_motivo ?? 'Sin dato' }]
                : [
                    { nombre: 'Despachó', valor: paso(pedido.despacho, pedido.despachado_en) },
                    { nombre: 'Recibió', valor: paso(pedido.recibio, pedido.recibido_en) },
                  ]),
              ...(pedido.nota === null ? [] : [{ nombre: 'Nota', valor: pedido.nota }]),
              ...(pedido.diferencia_nota === null
                ? []
                : [{ nombre: 'Qué pasó con la diferencia', valor: pedido.diferencia_nota }]),
            ]}
            acciones={
              <>
                {pedido.estado === 'pedido' && pedido.puede_recibir && (
                  <Boton
                    icono={Ban}
                    onClick={() => {
                      setAbierto('anular');
                    }}
                  >
                    Anular
                  </Boton>
                )}
                {pedido.estado === 'pedido' && deCentral && (
                  <Boton
                    icono={Truck}
                    variante="principal"
                    onClick={() => {
                      setAbierto('despachar');
                    }}
                  >
                    Despachar
                  </Boton>
                )}
                {pedido.estado === 'despachado' && pedido.puede_recibir && (
                  <Boton
                    icono={PackageCheck}
                    variante="principal"
                    onClick={() => {
                      setAbierto('recibir');
                    }}
                  >
                    Recibir
                  </Boton>
                )}
              </>
            }
          />
          <Tarjeta titulo="Productos">
            <TablaCompleta<LineaDePedido>
              nombre="productos del pedido"
              consulta={consulta}
              filasDe={pedido.lineas}
              vacia="Este pedido no tiene productos"
              claveDe={(linea) => String(linea.id)}
              sinDetalle="Esta fila ya muestra todo su detalle"
              columnas={[
                { id: 'insumo', titulo: 'Producto', valor: ({ insumo }) => insumo },
                {
                  id: 'lote',
                  titulo: 'Lote',
                  valor: ({ lote }) => lote,
                  celda: ({ lote, lote_id }) =>
                    lote === null ? (
                      '–'
                    ) : deCentral ? (
                      <Link to={conFiltros(`/red/lotes/${String(lote_id)}`)}>{lote}</Link>
                    ) : (
                      lote
                    ),
                },
                cantidad('pedido', 'Pidió', 'pedido_mil'),
                cantidad('despachado', 'Salió', 'despachado_mil'),
                cantidad('recibido', 'Llegó', 'recibido_mil'),
                ...(pedido.lineas.some(({ costo_unit_mc }) => costo_unit_mc !== null)
                  ? [
                      {
                        id: 'costo',
                        titulo: 'Costo',
                        numerica: true,
                        valor: ({ costo_unit_mc }: LineaDePedido) => costo_unit_mc,
                        celda: ({ costo_unit_mc, unidad_consumo }: LineaDePedido) =>
                          costo_unit_mc === null
                            ? '–'
                            : `${costoFino(costo_unit_mc)} por ${unidad_consumo}`,
                      },
                    ]
                  : []),
              ]}
            />
          </Tarjeta>
          {abierto === 'despachar' && (
            <DespacharPedido pedido={pedido} alCerrar={cerrar} alTerminar={terminar} />
          )}
          {abierto === 'recibir' && (
            <RecibirPedido pedido={pedido} alCerrar={cerrar} alTerminar={terminar} />
          )}
          {abierto === 'anular' && (
            <ConfirmarConMotivo
              titulo="Anular el pedido"
              aceptar="Anular"
              ruta={`${RUTAS.pedidosCentral.ruta}/${String(pedido.id)}/anulacion`}
              alCerrar={cerrar}
              alTerminar={() => {
                avisar('bien', 'El pedido quedó anulado.');
                terminar();
              }}
            >
              La cocina central ya no lo preparará.
            </ConfirmarConMotivo>
          )}
        </>
      )}
    </SegunConsulta>
  );
}

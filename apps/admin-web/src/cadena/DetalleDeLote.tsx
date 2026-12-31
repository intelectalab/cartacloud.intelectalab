import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { conUnidad, costoFino } from '../insumos/cantidades';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { ESTADOS_DE_PEDIDO, type LoteCompleto } from './tipos';

type Destino = LoteCompleto['destinos'][number];

export function DetalleDeLote() {
  const { id = '' } = useParams();
  const consulta = useConsulta<LoteCompleto>('lotes', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="El lote aparecerá aquí">
      {(lote) => {
        const medida = (valor: number) => conUnidad(valor, lote.unidad_consumo);
        return (
          <>
            <Detalle
              titulo={`Lote ${lote.codigo}`}
              estado={lote.queda_mil > 0 ? `Queda ${medida(lote.queda_mil)}` : 'Sin saldo'}
              datos={[
                { nombre: 'Preparación', valor: lote.insumo },
                { nombre: 'Cocina central', valor: lote.central },
                { nombre: 'Fecha', valor: fechaCorta(lote.producido_en) },
                { nombre: 'Lo registró', valor: lote.registro ?? 'Sin dato' },
                { nombre: 'Debía salir', valor: medida(lote.teorico_mil) },
                { nombre: 'Salió', valor: medida(lote.producido_mil) },
                {
                  nombre: 'Merma',
                  valor:
                    lote.merma_bp === null
                      ? medida(lote.merma_mil)
                      : `${medida(lote.merma_mil)} (${porcentaje(lote.merma_bp)})`,
                },
                ...(lote.costo_total_cent === null
                  ? []
                  : [{ nombre: 'Costo del lote', valor: soles(lote.costo_total_cent) }]),
                ...(lote.costo_unit_mc === null
                  ? []
                  : [
                      {
                        nombre: `Costo por ${lote.unidad_consumo}`,
                        valor: costoFino(lote.costo_unit_mc),
                      },
                    ]),
              ]}
            />
            <Tarjeta
              titulo="A dónde llegó"
              explica="Si hay un problema con este lote, estos son los locales que lo recibieron."
            >
              <TablaCompleta<Destino>
                nombre="locales que recibieron el lote"
                consulta={consulta}
                filasDe={lote.destinos}
                vacia="Este lote todavía no salió"
                claveDe={({ pedido_id }) => String(pedido_id)}
                destinoDe={({ pedido_id }) => `/red/pedidos/${String(pedido_id)}`}
                columnas={[
                  { id: 'local', titulo: 'Local', valor: ({ local }) => local },
                  {
                    id: 'fecha',
                    titulo: 'Salió el',
                    valor: ({ despachado_en }) => despachado_en,
                    celda: ({ despachado_en }) =>
                      despachado_en === null ? '–' : fechaCorta(despachado_en),
                  },
                  {
                    id: 'salio',
                    titulo: 'Salió',
                    numerica: true,
                    valor: ({ despachado_mil }) => despachado_mil,
                    celda: ({ despachado_mil }) =>
                      despachado_mil === null ? '–' : medida(despachado_mil),
                  },
                  {
                    id: 'llego',
                    titulo: 'Llegó',
                    numerica: true,
                    valor: ({ recibido_mil }) => recibido_mil,
                    celda: ({ recibido_mil }) =>
                      recibido_mil === null ? '–' : medida(recibido_mil),
                  },
                  {
                    id: 'estado',
                    titulo: 'Estado',
                    valor: ({ estado }) => ESTADOS_DE_PEDIDO[estado],
                  },
                ]}
              />
            </Tarjeta>
          </>
        );
      }}
    </SegunConsulta>
  );
}

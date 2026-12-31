import { Printer } from 'lucide-react';
import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { fechaCorta, soles } from '../util/formato';
import { TablaDeReparto } from './TablaDeReparto';
import { REGLAS, REPARTOS, type LiquidacionCompleta, type TipoDeReparto } from './tipos';

export function DetalleDeReparto({ tipo }: { tipo: TipoDeReparto }) {
  const { id = '' } = useParams();
  const consulta = useConsulta<LiquidacionCompleta>(tipo, {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="El reparto aparecerá aquí">
      {(datos) => (
        <div className="imprimible">
          <Detalle
            titulo={`${REPARTOS[tipo].uno} del ${fechaCorta(datos.desde)} al ${fechaCorta(datos.hasta)}`}
            datos={[
              { nombre: 'Local', valor: datos.local },
              { nombre: 'Repartido', valor: soles(datos.pozo_cent) },
              { nombre: 'Cómo se repartió', valor: REGLAS[datos.regla] },
              { nombre: 'Lo cerró', valor: datos.cerro },
              { nombre: 'Cerrado', valor: fechaCorta(datos.cerrada_en) },
              ...(datos.pozo_actual_cent === datos.pozo_cent
                ? []
                : [
                    {
                      nombre: 'Cambió después de cerrar',
                      valor: soles(datos.pozo_actual_cent - datos.pozo_cent),
                    },
                  ]),
            ]}
            acciones={
              <Boton
                icono={Printer}
                onClick={() => {
                  window.print();
                }}
              >
                Imprimir
              </Boton>
            }
          >
            <TablaDeReparto lineas={datos.lineas} regla={datos.regla} />
          </Detalle>
        </div>
      )}
    </SegunConsulta>
  );
}

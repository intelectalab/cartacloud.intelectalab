import { Ban, PackageCheck, Pencil } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, type Consulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { conUnidad } from '../insumos/cantidades';
import { fechaCorta, soles } from '../util/formato';
import { FormularioDeOrden } from './FormularioDeOrden';
import { RegistrarCompra } from './RegistrarCompra';
import { ESTADOS_DE_ORDEN, type LineaDeOrden, type OrdenCompleta } from './tipos';

function Ficha({ orden, consulta }: { orden: OrdenCompleta; consulta: Consulta<OrdenCompleta> }) {
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<'editar' | 'recibir' | 'cancelar' | null>(null);
  const local = String(orden.local_id);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const enCurso = orden.estado === 'emitida' || orden.estado === 'parcial';
  return (
    <>
      <Detalle
        titulo={`Orden ${String(orden.numero)} a ${orden.proveedor}`}
        estado={ESTADOS_DE_ORDEN[orden.estado]}
        datos={[
          { nombre: 'Pedida', valor: fechaCorta(orden.creado_en) },
          { nombre: 'La pidió', valor: orden.pidio ?? 'Sin dato' },
          {
            nombre: 'Debe llegar',
            valor: orden.entrega_en === null ? 'Sin fecha' : fechaCorta(orden.entrega_en),
          },
          { nombre: 'Total', valor: soles(orden.total_cent) },
          ...(orden.nota === null ? [] : [{ nombre: 'Nota', valor: orden.nota }]),
          ...(orden.cancelado_en === null
            ? []
            : [
                {
                  nombre: 'La canceló',
                  valor: `${orden.cancelado_por ?? 'Sin dato'}, ${fechaCorta(orden.cancelado_en)}`,
                },
                { nombre: 'Motivo', valor: orden.cancelado_motivo ?? 'Sin dato' },
              ]),
        ]}
        acciones={
          enCurso && (
            <>
              <Boton
                icono={Ban}
                onClick={() => {
                  setAbierto('cancelar');
                }}
              >
                Cancelar orden
              </Boton>
              <Boton
                icono={Pencil}
                motivo={orden.estado === 'parcial' ? 'Ya se recibió una parte' : null}
                onClick={() => {
                  setAbierto('editar');
                }}
              >
                Editar
              </Boton>
              <Boton
                icono={PackageCheck}
                variante="principal"
                onClick={() => {
                  setAbierto('recibir');
                }}
              >
                Recibir
              </Boton>
            </>
          )
        }
      />
      <Tarjeta titulo="Lo que pediste">
        <TablaCompleta<LineaDeOrden>
          nombre="insumos pedidos"
          consulta={consulta}
          filasDe={orden.lineas}
          vacia="Esta orden no tiene insumos"
          claveDe={({ insumo_id }) => String(insumo_id)}
          destinoDe={({ insumo_id }) => `/insumos/lista/${String(insumo_id)}`}
          columnas={[
            { id: 'insumo', titulo: 'Insumo', valor: ({ nombre }) => nombre },
            {
              id: 'pedido',
              titulo: 'Pediste',
              numerica: true,
              valor: ({ cantidad_compra_mil }) => cantidad_compra_mil,
              celda: ({ cantidad_compra_mil, unidad_compra }) =>
                conUnidad(cantidad_compra_mil, unidad_compra),
            },
            {
              id: 'recibido',
              titulo: 'Llegó',
              numerica: true,
              valor: ({ recibido_mil }) => recibido_mil,
              celda: ({ recibido_mil, unidad_compra }) => conUnidad(recibido_mil, unidad_compra),
            },
            {
              id: 'falta',
              titulo: 'Falta',
              numerica: true,
              valor: ({ falta_mil }) => falta_mil,
              celda: ({ falta_mil, unidad_compra }) =>
                falta_mil === 0 ? 'Nada' : conUnidad(falta_mil, unidad_compra),
            },
            {
              id: 'precio',
              titulo: 'Precio',
              numerica: true,
              valor: ({ precio_unit_cent }) => precio_unit_cent,
              celda: ({ precio_unit_cent, unidad_compra }) =>
                `${soles(precio_unit_cent)} por ${unidad_compra}`,
            },
          ]}
        />
        {orden.fuera_de_la_orden.length > 0 && (
          <p>
            {`También llegó: ${orden.fuera_de_la_orden
              .map(
                ({ nombre, recibido_mil, unidad_compra }) =>
                  `${nombre}, ${conUnidad(recibido_mil, unidad_compra)}`,
              )
              .join('; ')}.`}
          </p>
        )}
      </Tarjeta>
      {orden.recepciones.length > 0 && (
        <Tarjeta titulo="Lo que llegó">
          <TablaCompleta<OrdenCompleta['recepciones'][number]>
            nombre="compras de esta orden"
            consulta={consulta}
            filasDe={orden.recepciones}
            vacia="Todavía no llegó nada"
            claveDe={({ id }) => String(id)}
            destinoDe={({ id }) => `/compras/recibidas/${String(id)}`}
            columnas={[
              {
                id: 'fecha',
                titulo: 'Recibida',
                valor: ({ recibido_en }) => recibido_en,
                celda: ({ recibido_en }) => fechaCorta(recibido_en),
              },
              {
                id: 'comprobante',
                titulo: 'Comprobante',
                valor: ({ doc_proveedor }) => doc_proveedor ?? 'Sin número',
              },
              {
                id: 'total',
                titulo: 'Total',
                numerica: true,
                valor: ({ total_cent }) => total_cent,
                celda: ({ total_cent }) => soles(total_cent),
              },
            ]}
          />
        </Tarjeta>
      )}
      {abierto === 'editar' && (
        <FormularioDeOrden local={local} orden={orden} alCerrar={cerrar} alTerminar={terminar} />
      )}
      {abierto === 'recibir' && <RegistrarCompra local={local} orden={orden} alCerrar={cerrar} />}
      {abierto === 'cancelar' && (
        <ConfirmarConMotivo
          titulo={`Cancelar la orden ${String(orden.numero)}`}
          aceptar="Cancelar orden"
          ruta={`${RUTAS.ordenesDeCompra.ruta}/${String(orden.id)}/cancelacion`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'La orden quedó cancelada.');
            terminar();
          }}
        >
          Ya no se podrá recibir. Lo que ya llegó se conserva.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeOrden() {
  const { id = '' } = useParams();
  const consulta = useConsulta<OrdenCompleta>('ordenesDeCompra', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="La orden aparecerá aquí">
      {(orden) => <Ficha orden={orden} consulta={consulta} />}
    </SegunConsulta>
  );
}

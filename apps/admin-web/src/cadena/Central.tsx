import { ChefHat, Factory, Plus } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta, TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { conUnidad, costoFino } from '../insumos/cantidades';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { useInsumos } from '../insumos/consultas';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { Pedidos, type Central as Cocina } from './Pedidos';
import { Segmentos } from './Segmentos';
import type { Lote, RendimientoDeProducto, ResumenDeCentral } from './tipos';

function RegistrarLote({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: () => void }) {
  const centrales = useConsulta<{ datos: Cocina[] }>('pedidosCentral', {}, 'centrales');
  const { activos } = useInsumos();
  const cocinas = centrales.tipo === 'lista' ? centrales.datos.datos : [];
  return (
    <FormularioCorto
      titulo="Registrar un lote"
      ruta={RUTAS.lotes.ruta}
      hecho="El lote se registró y sus insumos bajaron del stock."
      campos={(borrador) => [
        {
          clave: 'central_id',
          etiqueta: 'Cocina central',
          tipo: 'lista',
          numerica: true,
          obligatorio: true,
          opciones: cocinas.map(({ id, nombre }) => ({ valor: String(id), nombre })),
        },
        {
          clave: 'insumo_id',
          etiqueta: 'Preparación',
          tipo: 'lista',
          numerica: true,
          obligatorio: true,
          opciones: activos
            .filter(({ es_preparacion }) => es_preparacion)
            .map(({ id, nombre }) => ({ valor: String(id), nombre })),
        },
        {
          clave: 'tandas_mil',
          etiqueta: 'Cuántas recetas hiciste',
          tipo: 'decimal',
          decimales: 3,
          maximo: 1_000_000_000,
          obligatorio: true,
          ayuda: 'Escribe 1 si hiciste la receta completa o 2 si la hiciste doble.',
        },
        {
          clave: 'producido_mil',
          etiqueta: 'Cuánto salió en total',
          tipo: 'decimal',
          decimales: 3,
          maximo: 1_000_000_000_000,
          unidad:
            activos.find(({ id }) => String(id) === borrador['insumo_id'])?.unidad_consumo ?? '',
          obligatorio: true,
          ayuda: 'Lo que pesaste o contaste al terminar. El costo se reparte sobre esta cantidad.',
        },
      ]}
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    >
      {centrales.tipo === 'lista' && cocinas.length === 0 && (
        <p>Primero crea un local de tipo cocina central en Configuración, Locales.</p>
      )}
    </FormularioCorto>
  );
}

function Lotes({ alCambiar }: { alCambiar: () => void }) {
  const { capacidades } = useSesion();
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <>
      <TablaPorCursor<Lote>
        nombre="lotes"
        ruta="lotes"
        parametros={{}}
        version={version}
        icono={Factory}
        vacia="Tus lotes aparecerán aquí"
        filtros={[
          {
            id: 'con_saldo',
            nombre: 'Disponibles',
            opciones: [
              { valor: 'true', nombre: 'Con saldo' },
              { valor: 'false', nombre: 'Agotados' },
            ],
          },
        ]}
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/red/lotes/${String(id)}`}
        columnas={[
          { id: 'codigo', titulo: 'Lote', valor: ({ codigo }) => codigo },
          { id: 'insumo', titulo: 'Preparación', valor: ({ insumo }) => insumo },
          { id: 'fecha', titulo: 'Fecha', valor: ({ producido_en }) => fechaCorta(producido_en) },
          {
            id: 'producido',
            titulo: 'Salió',
            numerica: true,
            valor: ({ producido_mil, unidad_consumo }) => conUnidad(producido_mil, unidad_consumo),
          },
          {
            id: 'merma',
            titulo: 'Merma',
            numerica: true,
            valor: ({ merma_bp }) => (merma_bp === null ? null : porcentaje(merma_bp)),
          },
          {
            id: 'queda',
            titulo: 'Queda',
            numerica: true,
            valor: ({ queda_mil, unidad_consumo }) => conUnidad(queda_mil, unidad_consumo),
          },
          ...(capacidades.has('receta.ver_costo')
            ? [
                {
                  id: 'costo',
                  titulo: 'Costo',
                  numerica: true,
                  valor: ({ costo_unit_mc, unidad_consumo }: Lote) =>
                    costo_unit_mc === null
                      ? null
                      : `${costoFino(costo_unit_mc)} por ${unidad_consumo}`,
                },
              ]
            : []),
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Registrar lote
          </Boton>
        }
      />
      {creando && (
        <RegistrarLote
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
            alCambiar();
          }}
        />
      )}
    </>
  );
}

export function Central() {
  const { local, desde, hasta } = useFiltros();
  const consulta = useConsulta<ResumenDeCentral>('resumenDeCentral', { desde, hasta });
  const { capacidades } = useSesion();
  const verCostos = capacidades.has('receta.ver_costo');
  return (
    <>
      <SegunConsulta consulta={consulta} espera="El resumen de tu cocina central aparecerá aquí">
        {(resumen) => (
          <dl className="datos resumen-de-cadena">
            {[
              ['Lotes en estas fechas', String(resumen.lotes)],
              ...(verCostos
                ? [
                    [
                      'Costo de lo producido',
                      resumen.costo_total_cent === null
                        ? 'Sin dato'
                        : soles(resumen.costo_total_cent),
                    ],
                  ]
                : []),
              ['Pedidos por despachar', String(resumen.por_atender)],
              [
                'Llegaron con diferencias',
                `${String(resumen.pedidos_con_diferencia)} de ${String(resumen.pedidos)}`,
              ],
            ].map(([nombre, valor]) => (
              <div key={nombre}>
                <dt>{nombre}</dt>
                <dd>{valor}</dd>
              </div>
            ))}
          </dl>
        )}
      </SegunConsulta>
      <Segmentos
        nombre="Cocina central"
        parametro="de"
        segmentos={[
          {
            id: 'lotes',
            nombre: 'Lotes',
            contenido: (
              <Lotes
                alCambiar={() => {
                  if (consulta.tipo === 'lista') consulta.recargar();
                }}
              />
            ),
          },
          {
            id: 'pedidos',
            nombre: 'Pedidos',
            contenido: <Pedidos local={local} base="/red" />,
          },
          {
            id: 'rendimiento',
            nombre: 'Rendimiento',
            contenido: (
              <TablaCompleta<RendimientoDeProducto>
                nombre="rendimiento por preparación"
                consulta={consulta}
                filasDe={consulta.tipo === 'lista' ? consulta.datos.productos : []}
                icono={ChefHat}
                vacia="No hubo lotes en estas fechas"
                claveDe={({ insumo_id }) => String(insumo_id)}
                sinDetalle="Esta fila ya muestra todo su detalle"
                columnas={[
                  { id: 'insumo', titulo: 'Preparación', valor: ({ insumo }) => insumo },
                  { id: 'lotes', titulo: 'Lotes', numerica: true, valor: ({ lotes }) => lotes },
                  {
                    id: 'teorico',
                    titulo: 'Debía salir',
                    numerica: true,
                    valor: ({ teorico_mil }) => teorico_mil,
                    celda: (una) => conUnidad(una.teorico_mil, una.unidad_consumo),
                  },
                  {
                    id: 'producido',
                    titulo: 'Salió',
                    numerica: true,
                    valor: ({ producido_mil }) => producido_mil,
                    celda: (una) => conUnidad(una.producido_mil, una.unidad_consumo),
                  },
                  {
                    id: 'merma',
                    titulo: 'Merma',
                    numerica: true,
                    valor: ({ merma_bp }) => merma_bp,
                    celda: ({ merma_bp }) => (merma_bp === null ? '–' : porcentaje(merma_bp)),
                  },
                  ...(verCostos
                    ? [
                        {
                          id: 'costo',
                          titulo: 'Costo',
                          numerica: true,
                          valor: ({ costo_total_cent }: RendimientoDeProducto) => costo_total_cent,
                          celda: ({ costo_total_cent }: RendimientoDeProducto) =>
                            costo_total_cent === null ? '–' : soles(costo_total_cent),
                        },
                      ]
                    : []),
                ]}
              />
            ),
          },
        ]}
      />
    </>
  );
}

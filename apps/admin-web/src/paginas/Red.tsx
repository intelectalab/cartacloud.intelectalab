import { ClipboardCheck, Factory, FileSpreadsheet, HandCoins, Store, Ticket } from 'lucide-react';
import { useConsulta, type Consulta } from '../api/contexto';
import { Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { porcentaje, soles } from '../util/formato';
import { contar } from './contar';
import { enCuentas, type LocalComparado, type ReporteDeRed } from './reportes';

type Medida = 'ticket_promedio_cent' | 'costo_insumos_bp' | 'costo_laboral_bp' | 'auditoria_bp';

const columna = (id: Medida, titulo: string, formato: (valor: number) => string) => ({
  id,
  titulo,
  numerica: true,
  valor: (local: LocalComparado) => local[id],
  celda: (local: LocalComparado) => {
    const valor = local[id];
    return valor === null ? '–' : formato(valor);
  },
});

function elMejor(
  locales: readonly LocalComparado[],
  medida: Medida,
  formato: (v: number) => string,
) {
  const mejor = locales
    .filter((local) => local[medida] !== null)
    .reduce<LocalComparado | null>(
      (lider, local) =>
        lider === null || (local[medida] ?? 0) > (lider[medida] ?? 0) ? local : lider,
      null,
    );
  return (
    mejor && (
      <span className="cifra-con-cambio">
        {contar(mejor[medida], formato)}
        <small>{mejor.nombre}</small>
      </span>
    )
  );
}

function Vista({ consulta }: { consulta: Consulta<ReporteDeRed> }) {
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  const locales = datos?.locales ?? [];
  const conVentas = locales
    .filter(({ venta_neta_cent }) => venta_neta_cent > 0)
    .sort((a, b) => b.venta_neta_cent - a.venta_neta_cent);
  const vendido = conVentas.reduce((suma, { venta_neta_cent }) => suma + venta_neta_cent, 0);
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Venta de la red',
            explica: 'Venta neta de todos tus locales, propios y franquicias.',
            destino: '/ventas',
            icono: HandCoins,
            valor: contar(datos?.venta_neta_cent, soles),
          },
          {
            nombre: 'Regalías',
            explica: 'Lo que toca facturar a tus franquicias. Todavía no se calcula.',
            destino: '/red?ver=comparativo',
            icono: FileSpreadsheet,
          },
          {
            nombre: 'Mejor ticket',
            explica: 'Local con el ticket promedio más alto.',
            destino: '/red?ver=comparativo',
            icono: Ticket,
            valor: elMejor(locales, 'ticket_promedio_cent', soles),
          },
          {
            nombre: 'Mejor auditoría',
            explica: 'Local con el puntaje promedio más alto en sus auditorías firmadas.',
            destino: '/personal?ver=listas',
            icono: ClipboardCheck,
            valor: elMejor(locales, 'auditoria_bp', porcentaje),
          },
        ]}
      />
      <Pestanas
        nombre="Red de locales"
        pestanas={[
          {
            id: 'comparativo',
            nombre: 'Comparativo',
            contenido: (
              <div className="graficos-apilados">
                {conVentas.length > 1 && (
                  <Barras
                    nombre="Parte de la venta de cada local"
                    barras={conVentas.map(({ nombre, venta_neta_cent, cuentas }) => ({
                      nombre,
                      valor: venta_neta_cent,
                      texto: porcentaje(Math.round((venta_neta_cent / vendido) * 1000) * 10),
                      detalle: enCuentas(cuentas),
                    }))}
                  />
                )}
                <TablaCompleta<LocalComparado>
                  nombre="locales comparados"
                  consulta={consulta}
                  filasDe={locales}
                  icono={Store}
                  vacia="La comparación de tus locales aparecerá aquí"
                  claveDe={({ local_id }) => String(local_id)}
                  sinDetalle="Esta fila ya muestra todo su detalle"
                  columnas={[
                    { id: 'nombre', titulo: 'Local', valor: ({ nombre }) => nombre },
                    {
                      id: 'venta',
                      titulo: 'Venta neta',
                      numerica: true,
                      valor: ({ venta_neta_cent }) => venta_neta_cent,
                      celda: ({ venta_neta_cent }) => soles(venta_neta_cent),
                    },
                    columna('ticket_promedio_cent', 'Ticket', soles),
                    ...(datos?.ve_costos === false
                      ? []
                      : [
                          columna('costo_insumos_bp', 'Insumos', porcentaje),
                          columna('costo_laboral_bp', 'Personal', porcentaje),
                        ]),
                    columna('auditoria_bp', 'Auditoría', porcentaje),
                  ]}
                />
              </div>
            ),
          },
          {
            id: 'central',
            nombre: 'Cocina central',
            contenido: (
              <Vacio
                icono={Factory}
                titulo="Tus lotes aparecerán aquí"
                explica="Lo producido en cada lote, su merma y su costo por porción."
              />
            ),
          },
        ]}
      />
    </>
  );
}

function Comparada() {
  const { desde, hasta } = useFiltros();
  return <Vista consulta={useConsulta<ReporteDeRed>('red', { desde, hasta })} />;
}

export function Red() {
  const { capacidadesDeEmpresa } = useSesion();
  return capacidadesDeEmpresa.has('cadena.comparar') ? (
    <Comparada />
  ) : (
    <Vista consulta={{ tipo: 'sin_ruta' }} />
  );
}

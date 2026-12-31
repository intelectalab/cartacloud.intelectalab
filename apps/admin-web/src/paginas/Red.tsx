import { ClipboardCheck, FileSpreadsheet, HandCoins, Ticket } from 'lucide-react';
import { useConsulta, type Consulta } from '../api/contexto';
import { AtencionDeRed } from '../cadena/AtencionDeRed';
import { Auditorias } from '../cadena/Auditorias';
import { CartaMaestra } from '../cadena/CartaMaestra';
import { Central } from '../cadena/Central';
import { Comparativo } from '../cadena/Comparativo';
import { Franquicias } from '../cadena/Franquicias';
import type { ReporteDeFranquicias } from '../cadena/tipos';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { useConsultaSi } from '../insumos/consultas';
import { porcentaje, soles } from '../util/formato';
import { contar } from './contar';
import { enCuentas, type LocalComparado, type ReporteDeRed } from './reportes';

type Medida = 'ticket_promedio_cent' | 'auditoria_bp';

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

function regaliasDe(consulta: Consulta<ReporteDeFranquicias | null>): number | null {
  const importes = (consulta.tipo === 'lista' ? (consulta.datos?.datos ?? []) : []).flatMap(
    ({ total_cent }) => (total_cent === null ? [] : [total_cent]),
  );
  return importes.length === 0 ? null : importes.reduce((suma, uno) => suma + uno, 0);
}

function Vista({ consulta }: { consulta: Consulta<ReporteDeRed> }) {
  const { capacidadesDeEmpresa } = useSesion();
  const compara = capacidadesDeEmpresa.has('cadena.comparar');
  const conFranquicias = capacidadesDeEmpresa.has('franquicia.gestionar');
  const { desde, hasta } = useFiltros();
  const franquicias = useConsultaSi<ReporteDeFranquicias>(conFranquicias, 'reporteDeFranquicias', {
    desde,
    hasta,
  });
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
            explica: 'Venta neta de tus locales. No incluye a tus franquicias.',
            destino: '/ventas',
            icono: HandCoins,
            valor: contar(datos?.venta_neta_cent, soles),
          },
          ...(conFranquicias
            ? [
                {
                  nombre: 'Regalías',
                  explica:
                    'Regalía y marketing de estas fechas, sin IGV. Solo cuenta a las franquicias que comparten sus ventas.',
                  destino: '/red?ver=franquicias&de=ventas',
                  icono: FileSpreadsheet,
                  valor: contar(regaliasDe(franquicias), soles),
                },
              ]
            : []),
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
            destino: '/personal?ver=listas&de=listas&momento=auditoria',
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
                <Comparativo consulta={consulta} franquicias={franquicias} />
                <section>
                  <h3>Lo que necesita tu atención</h3>
                  <AtencionDeRed red={consulta} franquicias={franquicias} />
                </section>
                {compara && (
                  <section>
                    <h3>Última auditoría</h3>
                    <Auditorias />
                  </section>
                )}
              </div>
            ),
          },
          ...(capacidadesDeEmpresa.has('cocina_central.gestionar')
            ? [{ id: 'central', nombre: 'Cocina central', contenido: <Central /> }]
            : []),
          ...(conFranquicias
            ? [
                {
                  id: 'franquicias',
                  nombre: 'Franquicias',
                  contenido: <Franquicias ventas={franquicias} />,
                },
                { id: 'carta', nombre: 'Carta de la marca', contenido: <CartaMaestra /> },
              ]
            : []),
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

import { usePeticion } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { Cargando, ErrorDeCarga, Vacio } from '@panel/componentes/Estados';
import {
  avanzar,
  cursorActual,
  guardarFilasPorPagina,
  INICIO,
  leerFilasPorPagina,
  retroceder,
} from '@panel/componentes/tabla/paginas';
import { Tabla } from '@panel/componentes/tabla/Tabla';
import { fechaCorta } from '@panel/util/formato';
import { SearchX, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { DescargarInteresados } from './DescargarInteresados';
import { Etapa } from './Etapa';
import { filtrosDe, useFiltrosDeInteresados, type Resumen } from './filtros';
import { nombreDeEtapa, nombreDeLocales, type Interesado } from './interesado';

export function Lista({ resumen }: { resumen: Resumen }) {
  const { consultados, busqueda, filtros } = useFiltrosDeInteresados(filtrosDe(resumen, true));
  const [porPagina, setPorPagina] = useState(leerFilasPorPagina);
  const [lugar, setLugar] = useState({ de: '', recorrido: INICIO });
  const lista = JSON.stringify([consultados, porPagina]);
  const camino = lugar.de === lista ? lugar.recorrido : INICIO;
  const tramo = { cursor: cursorActual(camino), limite: porPagina };
  const consulta = usePeticion('prospectos', JSON.stringify([lista, tramo]), (cliente, senal) =>
    cliente.listar<Interesado>(RUTAS.prospectos.ruta, consultados, tramo, senal),
  );
  const pagina = consulta.tipo === 'lista' ? consulta.datos : null;
  const filas = pagina?.datos ?? [];
  const siguiente = pagina?.siguienteCursor ?? null;
  const estado = () => {
    if (consulta.tipo === 'cargando') return <Cargando />;
    if (consulta.tipo === 'error') {
      return <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />;
    }
    if (filas.length > 0) return undefined;
    return Object.keys(consultados).length > 0 ? (
      <Vacio icono={SearchX} titulo="Nadie coincide">
        Prueba con otra palabra o quita los filtros.
      </Vacio>
    ) : (
      <Vacio icono={UsersRound} titulo="Todavía nadie pidió una demo" />
    );
  };
  return (
    <Tabla<Interesado>
      nombre="Interesados"
      filas={filas}
      estado={estado()}
      claveDe={({ id }) => String(id)}
      destinoDe={({ id }) => `/interesados/${String(id)}`}
      busqueda={busqueda}
      filtros={filtros}
      accionPrincipal={<DescargarInteresados filtros={consultados} />}
      orden={{
        valor: null,
        alCambiar: () => undefined,
        motivo: 'Primero salen los más recientes',
      }}
      paginas={{
        porPagina,
        alCambiarFilas: (cuantas) => {
          guardarFilasPorPagina(cuantas);
          setPorPagina(cuantas);
        },
        texto: `Página ${String(camino.length)}`,
        anterior:
          camino.length > 1
            ? () => {
                setLugar({ de: lista, recorrido: retroceder(camino) });
              }
            : null,
        siguiente:
          siguiente === null
            ? null
            : () => {
                setLugar({ de: lista, recorrido: avanzar(camino, siguiente) });
              },
      }}
      columnas={[
        { id: 'nombre', titulo: 'Nombre', valor: ({ nombre }) => nombre },
        { id: 'local', titulo: 'Local', valor: ({ local_nombre: local }) => local },
        { id: 'telefono', titulo: 'Teléfono', valor: ({ telefono }) => telefono },
        { id: 'tamano', titulo: 'Tamaño', valor: ({ locales }) => nombreDeLocales(locales) },
        { id: 'plan', titulo: 'Plan', valor: ({ plan_interes: plan }) => plan },
        { id: 'origen', titulo: 'Origen', valor: ({ origen }) => origen },
        {
          id: 'estado',
          titulo: 'Etapa',
          valor: ({ estado: etapa }) => nombreDeEtapa(etapa),
          celda: ({ estado: etapa }) => <Etapa estado={etapa} />,
        },
        {
          id: 'proximo',
          titulo: 'Próximo contacto',
          valor: ({ proximo_contacto: proximo }) =>
            proximo === null ? 'Sin fecha' : fechaCorta(proximo),
        },
        { id: 'llego', titulo: 'Llegó', valor: ({ creado_en: llego }) => fechaCorta(llego) },
      ]}
    />
  );
}

import { ChartColumnIncreasing, Plus, TicketPercent } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta, TablaPorCursor } from '../componentes/tabla/conexiones';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { accionesDeRecurso, useReactivar } from '../recursos/acciones';
import { ArchivarRecurso } from '../recursos/ArchivarRecurso';
import { soles } from '../util/formato';
import { FormularioDePromocion } from './FormularioDePromocion';
import {
  cuandoRige,
  ESTADOS,
  queDa,
  RECURSO_DE_PROMOCION,
  type Promocion,
} from './reglaDePromocion';

interface Resultado {
  promocion_id: number;
  nombre: string;
  usos: number;
  descuento_cent: number;
  venta_neta_cent: number;
  costo_cent: number;
  clientes: number;
  clientes_nuevos: number;
}

type Abierto = { tipo: 'crear' } | { tipo: 'editar' | 'archivar'; promocion: Promocion };

function Lista() {
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState<Abierto | null>(null);
  const [version, setVersion] = useState(0);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    setVersion(version + 1);
  };
  const reactivar = useReactivar(RECURSO_DE_PROMOCION, terminar);
  return (
    <>
      <TablaPorCursor<Promocion>
        nombre="promociones"
        ruta="promociones"
        parametros={{}}
        version={version}
        icono={TicketPercent}
        vacia="Tus promociones aparecerán aquí"
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/carta/promociones/${String(id)}`}
        columnas={[
          { id: 'nombre', titulo: 'Promoción', valor: ({ nombre }) => nombre },
          { id: 'da', titulo: 'Qué da', valor: queDa },
          { id: 'rige', titulo: 'Cuándo', valor: cuandoRige },
          { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS[estado] },
          { id: 'usos', titulo: 'Usos', numerica: true, valor: ({ usos }) => usos },
        ]}
        accionesDe={(promocion) =>
          accionesDeRecurso(
            RECURSO_DE_PROMOCION,
            promocion,
            (tipo) => {
              setAbierto({ tipo, promocion });
            },
            reactivar,
          )
        }
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setAbierto({ tipo: 'crear' });
            }}
          >
            Nueva promoción
          </Boton>
        }
      />
      {abierto?.tipo === 'crear' && (
        <FormularioDePromocion
          alCerrar={cerrar}
          alTerminar={(nueva) => {
            const { id } = nueva as Promocion;
            void navegar(conFiltros(`/carta/promociones/${String(id)}`));
          }}
        />
      )}
      {abierto?.tipo === 'editar' && (
        <FormularioDePromocion
          promocion={abierto.promocion}
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto?.tipo === 'archivar' && (
        <ArchivarRecurso
          recurso={RECURSO_DE_PROMOCION}
          fila={abierto.promocion}
          alCerrar={cerrar}
          alArchivar={terminar}
        />
      )}
    </>
  );
}

function Resultados() {
  const { local, desde, hasta } = useFiltros();
  const consulta = useConsulta<{ datos: Resultado[] }>('resultadoDePromociones', {
    local_id: local,
    desde,
    hasta,
  });
  return (
    <TablaCompleta<Resultado>
      nombre="resultados de promociones"
      consulta={consulta}
      filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
      icono={ChartColumnIncreasing}
      vacia="Ninguna promoción se usó en estas fechas"
      claveDe={({ promocion_id }) => String(promocion_id)}
      destinoDe={({ promocion_id }) => `/carta/promociones/${String(promocion_id)}`}
      columnas={[
        { id: 'nombre', titulo: 'Promoción', valor: ({ nombre }) => nombre },
        { id: 'usos', titulo: 'Usos', numerica: true, valor: ({ usos }) => usos },
        {
          id: 'descuento',
          titulo: 'Descontaste',
          numerica: true,
          valor: ({ descuento_cent }) => descuento_cent,
          celda: ({ descuento_cent }) => soles(descuento_cent),
        },
        {
          id: 'venta',
          titulo: 'Vendiste, sin IGV',
          numerica: true,
          valor: ({ venta_neta_cent }) => venta_neta_cent,
          celda: ({ venta_neta_cent }) => soles(venta_neta_cent),
        },
        {
          id: 'costo',
          titulo: 'Costó',
          numerica: true,
          valor: ({ costo_cent }) => costo_cent,
          celda: ({ costo_cent }) => soles(costo_cent),
        },
        { id: 'clientes', titulo: 'Clientes', numerica: true, valor: ({ clientes }) => clientes },
        {
          id: 'nuevos',
          titulo: 'Clientes nuevos',
          numerica: true,
          valor: ({ clientes_nuevos }) => clientes_nuevos,
        },
      ]}
    />
  );
}

export function Promociones() {
  const { capacidades } = useSesion();
  return (
    <Pestanas
      nombre="Promociones"
      pestanas={[
        { id: 'promociones', nombre: 'Promociones', contenido: <Lista /> },
        ...(capacidades.has('reporte.financiero')
          ? [{ id: 'resultados', nombre: 'Resultados', contenido: <Resultados /> }]
          : []),
      ]}
    />
  );
}

import { Clock, Fingerprint, Percent, Wallet } from 'lucide-react';
import { useCallback, useState } from 'react';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { ListasDeControl } from '../cadena/ListasDeControl';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Dotacion } from '../personal/Dotacion';
import { Equipo } from '../personal/Equipo';
import { Marcas } from '../personal/Marcas';
import { Repartos } from '../personal/Repartos';
import { horas, type CostoLaboral } from '../personal/tipos';
import { Turnos } from '../personal/Turnos';
import { porcentaje, soles } from '../util/formato';

function useCosto(version: number) {
  const { local, desde, hasta } = useFiltros();
  const parametros = { local_id: local, desde, hasta };
  return usePeticion('costoLaboral', JSON.stringify([parametros, version]), (cliente, senal) =>
    cliente.leer<CostoLaboral>(RUTAS.costoLaboral.ruta, parametros, senal),
  );
}

function ConCostos({ conReparto }: { conReparto: boolean }) {
  const [version, setVersion] = useState(0);
  const costo = useCosto(version);
  const datos = costo.tipo === 'lista' ? costo.datos : undefined;
  const alCambiar = useCallback(() => {
    setVersion((antes) => antes + 1);
  }, []);
  const parte = datos?.real.porcentaje_bp ?? null;
  const sinPareja = datos?.personas.reduce((total, una) => total + una.marcas_sin_pareja, 0);

  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Costo laboral',
            explica: 'Horas trabajadas en el periodo por el costo de cada persona.',
            destino: '/personal?ver=equipo',
            icono: Wallet,
            valor: datos && soles(datos.real.costo_cent),
          },
          {
            nombre: 'Sobre la venta',
            explica: 'Costo laboral como parte de la venta neta, para comparar con tu meta.',
            destino: '/configuracion/metas',
            icono: Percent,
            valor: parte === null ? undefined : porcentaje(parte),
          },
          {
            nombre: 'Horas trabajadas',
            explica: 'Suma de las horas entre cada entrada y su salida.',
            destino: '/personal?ver=marcas',
            icono: Clock,
            valor: datos && horas(datos.real.segundos),
          },
          {
            nombre: 'Marcas por corregir',
            explica: 'Entradas sin salida, o al revés. No suman horas hasta que las corrijas.',
            destino: '/personal?ver=marcas&estado=sin_pareja',
            icono: Fingerprint,
            valor: sinPareja,
          },
        ]}
      />
      <Secciones
        conReparto={conReparto}
        propias={[
          {
            id: 'equipo',
            nombre: 'Equipo',
            contenido: <Equipo costo={costo} alCambiar={alCambiar} />,
          },
          { id: 'turnos', nombre: 'Turnos', contenido: <Turnos alCambiar={alCambiar} /> },
          { id: 'dotacion', nombre: 'Personal sugerido', contenido: <Dotacion /> },
          { id: 'marcas', nombre: 'Marcas', contenido: <Marcas alCambiar={alCambiar} /> },
        ]}
      />
    </>
  );
}

function Secciones({
  propias = [],
  conReparto,
}: {
  propias?: Parameters<typeof Pestanas>[0]['pestanas'];
  conReparto: boolean;
}) {
  const { capacidades } = useSesion();
  const conListas = capacidades.has('turno.cerrar') || capacidades.has('reporte.operativo');
  return (
    <Pestanas
      nombre="Personal"
      pestanas={[
        ...propias,
        ...(conReparto ? [{ id: 'reparto', nombre: 'Reparto', contenido: <Repartos /> }] : []),
        ...(conListas
          ? [{ id: 'listas', nombre: 'Listas de control', contenido: <ListasDeControl /> }]
          : []),
      ]}
    />
  );
}

export function Personal() {
  const { capacidades } = useSesion();
  const conReparto = capacidades.has('propina.liquidar') || capacidades.has('recargo.liquidar');
  return capacidades.has('personal.programar') ? (
    <ConCostos conReparto={conReparto} />
  ) : (
    <Secciones conReparto={conReparto} />
  );
}

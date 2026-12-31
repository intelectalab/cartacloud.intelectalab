import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Grupos } from '../componentes/Grupos';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { conUnidad } from './cantidades';
import { FormularioDeInsumo } from './FormularioDeInsumo';
import {
  CAUSAS_DE_MERMA,
  CLASES_DE_MERMA,
  nombreDeOpcion,
  type Merma,
  type ResumenDeMermas,
} from './tipos';

const RESUMEN_POR_CLASE: Record<string, { nombre: string; explica: string }> = {
  preparacion: {
    nombre: 'De preparación',
    explica: 'Cáscara, hueso y limpieza. Ya está en tus recetas.',
  },
  almacen: { nombre: 'De almacén', explica: 'Lo que se venció, se dañó o faltó.' },
  servicio: { nombre: 'De servicio', explica: 'Platos anulados después de ir a cocina.' },
};

const contadas = (cuantas: number) =>
  `${String(cuantas)} ${cuantas === 1 ? 'pérdida' : 'pérdidas'}`;

const camposDe = (borrador: Borrador, unidad: string): readonly DefinicionDeCampo[] => [
  {
    clave: 'cantidad_mil',
    etiqueta: 'Cuánto se perdió',
    tipo: 'decimal',
    decimales: 3,
    maximo: 1000000000000,
    unidad,
    obligatorio: true,
  },
  {
    clave: 'causa',
    etiqueta: 'Qué pasó',
    tipo: 'lista',
    opciones: CAUSAS_DE_MERMA,
    obligatorio: true,
  },
  {
    clave: 'detalle',
    etiqueta: 'Detalle',
    tipo: 'texto',
    maximo: 200,
    obligatorio: borrador['causa'] === 'otro',
  },
];

export function Mermas({
  local,
  resumen,
  conCostos,
  alCambiar,
}: {
  local: string;
  resumen: ResumenDeMermas | null;
  conCostos: boolean;
  alCambiar: () => void;
}) {
  const { desde, hasta } = useFiltros();
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <>
      {resumen !== null && (
        <Grupos
          nombre="Mermas por clase"
          grupos={resumen.por_clase
            .filter(({ clase }) => conCostos || clase !== 'preparacion')
            .map(({ clase, registros, costo_cent, parte_bp }) => ({
              nombre: RESUMEN_POR_CLASE[clase]?.nombre ?? 'Otra',
              valor: costo_cent === null ? contadas(registros ?? 0) : soles(costo_cent),
              detalle: [
                parte_bp === null || parte_bp === 0 ? null : porcentaje(parte_bp),
                RESUMEN_POR_CLASE[clase]?.explica,
              ]
                .filter(Boolean)
                .join(': '),
              ...(clase === 'preparacion' ? {} : { destino: `/insumos?ver=mermas&clase=${clase}` }),
            }))}
        />
      )}
      <TablaPorCursor<Merma>
        key={local}
        nombre="mermas"
        ruta="mermas"
        exportar="mermas"
        parametros={{ local_id: local, desde, hasta }}
        version={version}
        sinBusqueda="Elige las fechas arriba"
        icono={Trash2}
        vacia="No hay mermas en estas fechas"
        claveDe={({ id }) => String(id)}
        filtros={[
          { id: 'clase', nombre: 'Clase', opciones: CLASES_DE_MERMA },
          { id: 'causa', nombre: 'Causa', opciones: CAUSAS_DE_MERMA },
        ]}
        columnas={[
          { id: 'fecha', titulo: 'Fecha', valor: ({ ocurrido_en }) => fechaCorta(ocurrido_en) },
          {
            id: 'que',
            titulo: 'Qué se perdió',
            valor: ({ insumo, producto }) => insumo ?? producto,
          },
          {
            id: 'cantidad',
            titulo: 'Cantidad',
            numerica: true,
            valor: ({ cantidad_mil, unidad_consumo }) => conUnidad(cantidad_mil, unidad_consumo),
          },
          {
            id: 'clase',
            titulo: 'Clase',
            valor: ({ clase }) => nombreDeOpcion(CLASES_DE_MERMA, clase),
          },
          {
            id: 'causa',
            titulo: 'Causa',
            valor: ({ causa, detalle }) =>
              [nombreDeOpcion(CAUSAS_DE_MERMA, causa), detalle].filter(Boolean).join(': '),
          },
          { id: 'quien', titulo: 'La registró', valor: ({ registrado_por }) => registrado_por },
          ...(conCostos
            ? [
                {
                  id: 'costo',
                  titulo: 'Costo',
                  numerica: true,
                  valor: ({ costo_cent }: Merma) =>
                    costo_cent === null ? null : soles(costo_cent),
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
            Registrar merma
          </Boton>
        }
      />
      {creando && (
        <FormularioDeInsumo
          titulo="Registrar merma"
          etiqueta="Insumo"
          campos={camposDe}
          ruta={RUTAS.mermas.ruta}
          local={local}
          aviso="La merma se registró y el stock bajó."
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

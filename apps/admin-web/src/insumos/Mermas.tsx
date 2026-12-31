import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { fechaCorta, soles } from '../util/formato';
import { conUnidad } from './cantidades';
import { FormularioDeInsumo } from './FormularioDeInsumo';
import { CAUSAS_DE_MERMA, CLASES_DE_MERMA, nombreDeOpcion, type Merma } from './tipos';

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
  conCostos,
  alCambiar,
}: {
  local: string;
  conCostos: boolean;
  alCambiar: () => void;
}) {
  const { desde, hasta } = useFiltros();
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <>
      <TablaPorCursor<Merma>
        key={local}
        nombre="mermas"
        ruta="mermas"
        parametros={{ local_id: local, desde, hasta }}
        version={version}
        sinBusqueda="Elige las fechas arriba"
        icono={Trash2}
        vacia="No hay mermas en estas fechas"
        claveDe={({ id }) => String(id)}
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

import { CookingPot, Plus } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { fechaCorta } from '../util/formato';
import { conUnidad, costoFino } from './cantidades';
import { FormularioDeInsumo } from './FormularioDeInsumo';
import type { Produccion } from './tipos';

const camposDe = (_borrador: Borrador, unidad: string): readonly DefinicionDeCampo[] => [
  {
    clave: 'tandas_mil',
    etiqueta: 'Cuántas recetas hiciste',
    tipo: 'decimal',
    decimales: 3,
    maximo: 1000000000,
    obligatorio: true,
    ayuda: 'Escribe 1 si hiciste la receta completa, 2 si la hiciste doble o 0.5 si fue la mitad.',
  },
  {
    clave: 'producido_mil',
    etiqueta: 'Cuánto salió en total',
    tipo: 'decimal',
    decimales: 3,
    maximo: 1000000000000,
    unidad,
    obligatorio: true,
    ayuda: 'Lo que pesaste o mediste al terminar. Con eso se calcula su costo real.',
  },
];

export function Producciones({ local, conCostos }: { local: string; conCostos: boolean }) {
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <>
      <TablaPorCursor<Produccion>
        key={local}
        nombre="producciones"
        ruta="producciones"
        exportar="producciones"
        parametros={{ local_id: local }}
        version={version}
        sinBusqueda="De la más reciente a la más antigua"
        icono={CookingPot}
        vacia="Lo que produzcas en cocina aparecerá aquí"
        claveDe={({ id }) => id}
        columnas={[
          { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
          { id: 'insumo', titulo: 'Preparación', valor: ({ insumo }) => insumo },
          {
            id: 'cantidad',
            titulo: 'Salió',
            numerica: true,
            valor: ({ cantidad_mil, unidad_consumo }) => conUnidad(cantidad_mil, unidad_consumo),
          },
          ...(conCostos
            ? [
                {
                  id: 'costo',
                  titulo: 'Costo',
                  numerica: true,
                  valor: ({ costo_unit_mc, unidad_consumo }: Produccion) =>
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
            Registrar producción
          </Boton>
        }
      />
      {creando && (
        <FormularioDeInsumo
          titulo="Registrar producción"
          etiqueta="Preparación"
          campos={camposDe}
          acepta={({ es_preparacion }) => es_preparacion}
          sinOpciones="Todavía no hay preparaciones"
          ruta={RUTAS.producciones.ruta}
          local={local}
          aviso="La producción se registró y sus insumos bajaron del stock."
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
    </>
  );
}

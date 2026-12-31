import { Users } from 'lucide-react';
import { useState } from 'react';
import type { Consulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { deEntero, type DefinicionDeCampo } from '../formulario/campos';
import { soles } from '../util/formato';
import { FormularioLateral } from './FormularioLateral';
import { horas, type CostoLaboral, type HorasDePersona, type Integrante } from './tipos';
import { useEquipo } from './useEquipo';

const COSTO: DefinicionDeCampo = {
  clave: 'costo_hora_cent',
  etiqueta: 'Costo por hora',
  tipo: 'decimal',
  decimales: 2,
  maximo: 10000000,
  unidad: 'soles',
  obligatorio: true,
  ayuda: 'Lo que te cuesta una hora de esta persona. Vale para los turnos y las horas desde ahora.',
};

interface Fila extends Integrante {
  suyas: HorasDePersona[];
  editable: boolean;
}

const sumar = (
  { suyas }: Fila,
  campo: 'programado_seg' | 'trabajado_seg' | 'diferencia_seg' | 'costo_real_cent',
): number => suyas.reduce((total, una) => total + una[campo], 0);

function unir(equipo: readonly Integrante[], personas: readonly HorasDePersona[]): Fila[] {
  const activos = new Set(equipo.map(({ id }) => id));
  const otros = new Map(
    personas
      .filter(({ usuario_id }) => !activos.has(usuario_id))
      .map(({ usuario_id: id, nombre, puesto }) => [
        id,
        { id, nombre, puesto, costo_hora_cent: null, editable: false },
      ]),
  );
  return [...equipo.map((uno) => ({ ...uno, editable: true })), ...otros.values()].map((uno) => ({
    ...uno,
    suyas: personas.filter(({ usuario_id }) => usuario_id === uno.id),
  }));
}

export function Equipo({
  costo,
  alCambiar,
}: {
  costo: Consulta<CostoLaboral>;
  alCambiar: () => void;
}) {
  const { local, desde, hasta } = useFiltros();
  const [version, setVersion] = useState(0);
  const [elegida, setElegida] = useState<Integrante | null>(null);
  const equipo = useEquipo(local, version);
  const consulta = equipo.tipo === 'lista' ? costo : equipo;
  const filas =
    equipo.tipo === 'lista' && costo.tipo === 'lista'
      ? unir(equipo.datos, costo.datos.personas)
      : [];

  return (
    <>
      <TablaCompleta<Fila>
        nombre="equipo"
        consulta={consulta}
        exportar={{ reporte: 'costo_laboral', parametros: { local_id: local, desde, hasta } }}
        filasDe={filas}
        icono={Users}
        vacia="Tu equipo aparecerá aquí"
        claveDe={({ id }) => String(id)}
        sinDetalle="Sus horas están en Marcas"
        columnas={[
          {
            id: 'persona',
            titulo: 'Persona',
            valor: ({ nombre }) => nombre,
            insignia: ({ suyas }) =>
              suyas.some(({ marcas_sin_pareja }) => marcas_sin_pareja > 0)
                ? 'Marcas por corregir'
                : null,
          },
          { id: 'puesto', titulo: 'Puesto', valor: ({ puesto }) => puesto ?? 'Sin puesto' },
          {
            id: 'costo_hora',
            titulo: 'Costo por hora',
            numerica: true,
            valor: ({ costo_hora_cent }) => costo_hora_cent,
            celda: ({ costo_hora_cent }) =>
              costo_hora_cent === null ? 'Sin costo' : soles(costo_hora_cent),
          },
          {
            id: 'programado',
            titulo: 'Programado',
            numerica: true,
            valor: (fila) => sumar(fila, 'programado_seg'),
            celda: (fila) => horas(sumar(fila, 'programado_seg')),
          },
          {
            id: 'trabajado',
            titulo: 'Trabajado',
            numerica: true,
            valor: (fila) => sumar(fila, 'trabajado_seg'),
            celda: (fila) => horas(sumar(fila, 'trabajado_seg')),
          },
          {
            id: 'diferencia',
            titulo: 'Diferencia',
            numerica: true,
            valor: (fila) => sumar(fila, 'diferencia_seg'),
            celda: (fila) => horas(sumar(fila, 'diferencia_seg')),
          },
          {
            id: 'costo',
            titulo: 'Costo real',
            numerica: true,
            valor: (fila) => sumar(fila, 'costo_real_cent'),
            celda: (fila) =>
              fila.suyas.some(({ sin_costo }) => sin_costo)
                ? 'Falta su costo'
                : soles(sumar(fila, 'costo_real_cent')),
          },
        ]}
        accionesDe={(fila) =>
          fila.editable
            ? [
                {
                  tipo: 'editar',
                  nombre: `Cambiar el costo por hora de ${fila.nombre}`,
                  alUsar: () => {
                    setElegida(fila);
                  },
                },
              ]
            : []
        }
      />
      {elegida && (
        <FormularioLateral
          titulo={`Costo por hora de ${elegida.nombre}`}
          campos={[COSTO]}
          inicial={{
            costo_hora_cent:
              elegida.costo_hora_cent === null ? '' : deEntero(elegida.costo_hora_cent, 2),
          }}
          aviso="El costo por hora quedó guardado."
          envioDe={(valores) => ({
            metodo: 'modificar',
            ruta: `${RUTAS.personal.ruta}/${String(elegida.id)}`,
            cuerpo: { ...valores, ...(local === null ? {} : { local_id: Number(local) }) },
          })}
          alCerrar={() => {
            setElegida(null);
          }}
          alTerminar={() => {
            setElegida(null);
            setVersion((antes) => antes + 1);
            alCambiar();
          }}
        />
      )}
    </>
  );
}

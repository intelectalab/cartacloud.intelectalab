import { useConsulta } from '@panel/api/contexto';
import { SegunConsulta } from '@panel/componentes/Estados';
import { Pestanas } from '@panel/componentes/Pestanas';
import { Cifras } from '@panel/componentes/Tarjeta';
import { porcentaje } from '@panel/util/formato';
import { CalendarClock, Handshake, Presentation, UserPlus, UsersRound } from 'lucide-react';
import type { Resumen } from './filtros';
import { Lista } from './Lista';
import { Tablero } from './Tablero';

const LISTA = '/interesados?ver=lista';

export function Interesados() {
  const consulta = useConsulta<Resumen>('prospectos', {}, 'resumen');
  return (
    <SegunConsulta consulta={consulta} espera="Interesados">
      {(resumen) => (
        <>
          <Cifras
            cifras={[
              {
                nombre: 'Interesados',
                explica: 'Todas las personas que llegaron por el sitio web.',
                destino: LISTA,
                valor: resumen.cifras.total,
                icono: UsersRound,
              },
              {
                nombre: 'Sin contactar',
                explica: 'Siguen en la etapa Nuevo. Escríbeles el mismo día.',
                destino: `${LISTA}&estado=nuevo`,
                valor: resumen.cifras.sin_contactar,
                icono: UserPlus,
              },
              {
                nombre: 'Toca contactar',
                explica: 'Su próximo contacto es hoy o ya pasó.',
                destino: `${LISTA}&por_contactar=si`,
                valor: resumen.cifras.por_contactar,
                icono: CalendarClock,
              },
              {
                nombre: 'Con demo',
                explica: 'Tienen una demo acordada.',
                destino: `${LISTA}&estado=demo`,
                valor: resumen.cifras.con_demo,
                icono: Presentation,
              },
              {
                nombre: 'Tasa de cierre',
                explica: 'De los que ya decidieron, cuántos aceptaron.',
                destino: `${LISTA}&estado=cliente`,
                valor:
                  resumen.cifras.cierre_bp === null
                    ? undefined
                    : porcentaje(resumen.cifras.cierre_bp),
                icono: Handshake,
              },
            ]}
          />
          <Pestanas
            nombre="Vistas de interesados"
            pestanas={[
              {
                id: 'tablero',
                nombre: 'Tablero',
                contenido: (
                  <Tablero
                    resumen={resumen}
                    alCambiar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
                  />
                ),
              },
              { id: 'lista', nombre: 'Lista', contenido: <Lista resumen={resumen} /> },
            ]}
          />
        </>
      )}
    </SegunConsulta>
  );
}

import { History } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import { describirAccion } from './acciones';

interface Registro {
  id: number;
  creado_en: string;
  accion: string;
  objeto_tipo: string | null;
  persona: string | null;
  local: string | null;
}

export function Historial() {
  const { local } = useFiltros();
  return (
    <Tarjeta
      titulo="Historial"
      explica="Quién cambió qué y cuándo. Nadie puede editar ni borrar este registro. Busca por el nombre de la persona."
    >
      <TablaPorCursor<Registro>
        nombre="cambios"
        ruta="historial"
        parametros={{ local_id: local }}
        icono={History}
        vacia="Los cambios de tu equipo aparecerán aquí"
        columnas={[
          { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
          { id: 'persona', titulo: 'Persona', valor: ({ persona }) => persona ?? 'Sistema' },
          {
            id: 'accion',
            titulo: 'Qué hizo',
            valor: ({ accion, objeto_tipo }) => describirAccion(accion, objeto_tipo),
          },
          {
            id: 'local',
            titulo: 'Local',
            valor: ({ local: nombre }) => nombre ?? 'Toda la empresa',
          },
        ]}
        claveDe={({ id }) => String(id)}
      />
    </Tarjeta>
  );
}

import { TablaPorCursor } from '@panel/componentes/tabla/conexiones';
import { fechaCorta } from '@panel/util/formato';
import { UsersRound } from 'lucide-react';
import { Etapa } from './Etapa';
import { ETAPAS, nombreDeEtapa, type Interesado } from './interesado';

export function Interesados() {
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <TablaPorCursor<Interesado>
          nombre="Interesados"
          ruta="prospectos"
          parametros={{}}
          vacia="Todavía nadie pidió una demo"
          icono={UsersRound}
          claveDe={({ id }) => String(id)}
          destinoDe={({ id }) => `/interesados/${String(id)}`}
          filtros={[{ id: 'estado', nombre: 'Etapa', opciones: ETAPAS }]}
          columnas={[
            { id: 'nombre', titulo: 'Nombre', valor: ({ nombre }) => nombre },
            { id: 'local', titulo: 'Local', valor: ({ local_nombre }) => local_nombre },
            { id: 'telefono', titulo: 'Teléfono', valor: ({ telefono }) => telefono },
            { id: 'plan', titulo: 'Plan', valor: ({ plan_interes }) => plan_interes },
            {
              id: 'estado',
              titulo: 'Etapa',
              valor: ({ estado }) => nombreDeEtapa(estado),
              celda: ({ estado }) => <Etapa estado={estado} />,
            },
            {
              id: 'proximo',
              titulo: 'Próximo contacto',
              valor: ({ proximo_contacto }) =>
                proximo_contacto === null ? null : fechaCorta(proximo_contacto),
            },
            { id: 'llego', titulo: 'Llegó', valor: ({ creado_en }) => fechaCorta(creado_en) },
          ]}
        />
      </div>
    </section>
  );
}

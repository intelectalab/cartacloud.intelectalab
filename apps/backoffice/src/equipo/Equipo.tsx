import { useConsulta, useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { ConfirmarConMotivo } from '@panel/componentes/ConfirmarConMotivo';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import type { DefinicionDeCampo } from '@panel/formulario/campos';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { UserPlus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { EnlaceDeAcceso, type Enlace } from '../estructura/EnlaceDeAcceso';

interface Integrante {
  id: number;
  nombre: string;
  correo: string | null;
  estado: 'activa' | 'invitada' | 'suspendida';
  segundo_factor: boolean;
  suspendido_motivo: string | null;
  es_propia: boolean;
}

const ESTADOS = {
  activa: { nombre: 'Activa', tono: 'bien' },
  invitada: { nombre: 'Aún no entra', tono: 'atencion' },
  suspendida: { nombre: 'Sin acceso', tono: 'mal' },
} as const;

const CAMPOS: readonly DefinicionDeCampo[] = [
  { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true, maximo: 120 },
  { clave: 'correo', etiqueta: 'Correo', tipo: 'texto', obligatorio: true, maximo: 254 },
];

export function Equipo() {
  const consulta = useConsulta<{ datos: Integrante[] }>('equipoInterno');
  const { enviar } = useEnvio();
  const avisar = useAvisar();
  const [invitando, setInvitando] = useState(false);
  const [porSuspender, setPorSuspender] = useState<Integrante | null>(null);
  const [enlace, setEnlace] = useState<(Enlace & { de: string }) | null>(null);
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const pedir = (persona: Integrante, accion: string) =>
    enviar(
      'crear',
      `${RUTAS.equipoInterno.ruta}/${String(persona.id)}/${accion}`,
      {},
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
  const darEnlace = async (persona: Integrante) => {
    const hecho = await pedir(persona, 'enlace');
    if (hecho !== null) setEnlace({ ...(hecho.respuesta as Enlace), de: persona.nombre });
  };
  const reactivar = async (persona: Integrante) => {
    if ((await pedir(persona, 'reactivacion')) === null) return;
    avisar('bien', `${persona.nombre} vuelve a tener acceso`);
    recargar();
  };
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <TablaCompleta<Integrante>
          nombre="Equipo"
          consulta={consulta}
          filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
          vacia="Invita a tu equipo"
          icono={UsersRound}
          claveDe={({ id }) => String(id)}
          sinDetalle="Todo se ve en esta lista"
          accionPrincipal={
            <Boton
              icono={UserPlus}
              variante="principal"
              onClick={() => {
                setInvitando(true);
              }}
            >
              Invitar persona
            </Boton>
          }
          accionesDe={(persona) =>
            persona.estado === 'suspendida'
              ? [
                  {
                    tipo: 'reactivar',
                    nombre: `Devolver el acceso a ${persona.nombre}`,
                    alUsar: () => {
                      void reactivar(persona);
                    },
                  },
                ]
              : [
                  {
                    tipo: 'editar',
                    nombre: `Dar un enlace nuevo a ${persona.nombre}`,
                    alUsar: () => {
                      void darEnlace(persona);
                    },
                  },
                  {
                    tipo: 'desactivar',
                    nombre: `Quitar el acceso a ${persona.nombre}`,
                    motivo: persona.es_propia ? 'No puedes quitarte el acceso' : null,
                    alUsar: () => {
                      setPorSuspender(persona);
                    },
                  },
                ]
          }
          columnas={[
            {
              id: 'nombre',
              titulo: 'Nombre',
              valor: ({ nombre }) => nombre,
              insignia: ({ es_propia: propia }) => (propia ? 'Tú' : null),
            },
            { id: 'correo', titulo: 'Correo', valor: ({ correo }) => correo },
            {
              id: 'estado',
              titulo: 'Acceso',
              valor: ({ estado }) => ESTADOS[estado].nombre,
              celda: ({ estado, suspendido_motivo: motivo }) => (
                <>
                  <span className={`insignia insignia-${ESTADOS[estado].tono}`}>
                    {ESTADOS[estado].nombre}
                  </span>
                  {motivo !== null && <small className="motivo-del-acceso">{motivo}</small>}
                </>
              ),
            },
            {
              id: 'pasos',
              titulo: 'Dos pasos',
              valor: ({ segundo_factor: activo }) => (activo ? 'Activos' : 'Pendientes'),
            },
          ]}
        />
      </div>
      {invitando && (
        <FormularioCorto
          titulo="Invitar persona"
          campos={CAMPOS}
          ruta={RUTAS.equipoInterno.ruta}
          guardar="Crear enlace"
          hecho="El enlace está listo"
          alCerrar={() => {
            setInvitando(false);
          }}
          alTerminar={(respuesta) => {
            setInvitando(false);
            setEnlace({ ...(respuesta as Enlace), de: 'tu equipo' });
            recargar();
          }}
        />
      )}
      {porSuspender !== null && (
        <ConfirmarConMotivo
          titulo={`Quitar el acceso a ${porSuspender.nombre}`}
          aceptar="Quitar acceso"
          ruta={`${RUTAS.equipoInterno.ruta}/${String(porSuspender.id)}/suspension`}
          alCerrar={() => {
            setPorSuspender(null);
          }}
          alTerminar={() => {
            setPorSuspender(null);
            recargar();
          }}
        >
          Se cierran sus sesiones ahora mismo. Lo que hizo queda guardado y puedes devolverle el
          acceso.
        </ConfirmarConMotivo>
      )}
      {enlace !== null && (
        <EnlaceDeAcceso
          de={enlace.de}
          enlace={enlace}
          alCerrar={() => {
            setEnlace(null);
          }}
        />
      )}
    </section>
  );
}

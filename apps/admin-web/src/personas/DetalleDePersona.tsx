import {
  Building2,
  KeyRound,
  Link2,
  Mail,
  MailX,
  Pencil,
  Plus,
  Store,
  UserCheck,
  UserX,
} from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import { ArchivarRecurso } from '../recursos/ArchivarRecurso';
import { FormularioDeRecurso } from '../recursos/FormularioDeRecurso';
import { RECURSOS } from '../recursos/recursos';
import { clases } from '../util/clases';
import { AsignarRol } from './AsignarRol';
import { CrearEnlace } from './CrearEnlace';
import { PinYAutorizaciones } from './PinYAutorizaciones';
import { PonerPin } from './PonerPin';
import type { Asignacion, Persona } from './tipos';

type Abierto = 'editar' | 'desactivar' | 'asignar' | 'enlace' | 'pin' | Asignacion;

function Ficha({ persona, recargar }: { persona: Persona; recargar: () => void }) {
  const sesion = useSesion();
  const avisar = useAvisar();
  const { enviar, enviando } = useEnvio();
  const [abierto, setAbierto] = useState<Abierto | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  const inactiva = persona.activo ? null : 'Primero reactiva a esta persona';
  const deEmpresa = sesion.capacidadesDeEmpresa.has('usuario.gestionar');
  const propia = persona.id === sesion.id ? 'No puedes cambiar tu propio acceso' : null;

  const reactivar = async () => {
    const ruta = `${RUTAS.usuarios.ruta}/${String(persona.id)}/alta`;
    const hecho = await enviar('crear', ruta, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', `${persona.nombre} puede volver a trabajar.`);
    recargar();
  };

  return (
    <>
      <Detalle
        titulo={persona.nombre}
        estado={persona.activo ? undefined : 'desactivada'}
        datos={[
          { nombre: 'Puesto', valor: persona.puesto ?? 'Sin dato' },
          { nombre: 'Usuario de caja', valor: persona.usuario_pos },
          ...(deEmpresa ? [{ nombre: 'Documento', valor: persona.documento ?? 'Sin dato' }] : []),
          { nombre: 'Teléfono', valor: persona.telefono ?? 'Sin dato' },
        ]}
        acciones={
          deEmpresa && (
            <>
              <Boton
                icono={Pencil}
                motivo={inactiva}
                onClick={() => {
                  setAbierto('editar');
                }}
              >
                Editar
              </Boton>
              {persona.activo ? (
                <Boton
                  icono={UserX}
                  motivo={propia}
                  onClick={() => {
                    setAbierto('desactivar');
                  }}
                >
                  Desactivar
                </Boton>
              ) : (
                <Boton
                  icono={UserCheck}
                  variante="principal"
                  motivo={enviando ? 'Reactivando' : null}
                  onClick={() => {
                    void reactivar();
                  }}
                >
                  Reactivar
                </Boton>
              )}
            </>
          )
        }
      />
      <div className="bloques">
        <Tarjeta
          titulo="Roles"
          explica="Una persona puede tener un rol en cada local, o uno para toda la empresa."
          accion={
            <Boton
              icono={Plus}
              motivo={inactiva ?? propia}
              onClick={() => {
                setAbierto('asignar');
              }}
            >
              Asignar rol
            </Boton>
          }
        >
          {persona.asignaciones.length === 0 ? (
            <Vacio icono={KeyRound} titulo="Todavía no tiene un rol">
              Asígnale uno para que pueda trabajar.
            </Vacio>
          ) : (
            <ul className="renglones">
              {persona.asignaciones.map((asignacion) => {
                const Icono = asignacion.local === null ? Building2 : Store;
                return (
                  <li key={asignacion.id}>
                    <span className="renglon-icono">
                      <Icono size={19} aria-hidden />
                    </span>
                    <span>
                      {asignacion.rol}
                      <small>{asignacion.local ?? 'Toda la empresa'}</small>
                    </span>
                    <Boton
                      motivo={propia}
                      variante="tenue"
                      onClick={() => {
                        setAbierto(asignacion);
                      }}
                    >
                      Retirar
                    </Boton>
                  </li>
                );
              })}
            </ul>
          )}
        </Tarjeta>
        {deEmpresa && (
          <>
            <Tarjeta
              titulo="Acceso al panel"
              explica="Con un enlace, la persona crea su contraseña y entra al panel. Para la caja usa su usuario y su PIN."
            >
              <ul className="renglones">
                <li className={clases(persona.correo === null && 'renglon-apagado')}>
                  <span className="renglon-icono">
                    {persona.correo === null ? (
                      <MailX size={19} aria-hidden />
                    ) : (
                      <Mail size={19} aria-hidden />
                    )}
                  </span>
                  <span className="recortado">{persona.correo ?? 'Todavía no tiene acceso'}</span>
                  <Boton
                    icono={Link2}
                    variante={persona.correo === null ? 'principal' : 'secundario'}
                    motivo={inactiva}
                    onClick={() => {
                      setAbierto('enlace');
                    }}
                  >
                    Crear enlace
                  </Boton>
                </li>
              </ul>
            </Tarjeta>
            <PinYAutorizaciones
              persona={persona}
              inactiva={inactiva}
              propia={propia}
              recargar={recargar}
              alPonerPin={() => {
                setAbierto('pin');
              }}
            />
          </>
        )}
      </div>
      {abierto === 'editar' && (
        <FormularioDeRecurso
          recurso="usuarios"
          fila={persona}
          alCerrar={cerrar}
          alGuardar={terminar}
        />
      )}
      {abierto === 'desactivar' && (
        <ArchivarRecurso
          recurso={RECURSOS.usuarios}
          fila={persona}
          alCerrar={cerrar}
          alArchivar={terminar}
        />
      )}
      {abierto === 'asignar' && (
        <AsignarRol persona={persona} alCerrar={cerrar} alTerminar={terminar} />
      )}
      {abierto === 'pin' && <PonerPin persona={persona} alCerrar={cerrar} alTerminar={terminar} />}
      {abierto === 'enlace' && <CrearEnlace persona={persona} alCerrar={terminar} />}
      {abierto !== null && typeof abierto === 'object' && (
        <ConfirmarConMotivo
          titulo={`Retirar el rol ${abierto.rol}`}
          aceptar="Retirar"
          ruta={`/v1/asignaciones/${String(abierto.id)}/retiro`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', `${persona.nombre} ya no tiene el rol ${abierto.rol}.`);
            terminar();
          }}
        >
          Pierde sus permisos en {abierto.local ?? 'toda la empresa'}.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDePersona() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Persona>('usuarios', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(persona) => (
        <Ficha
          persona={persona}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

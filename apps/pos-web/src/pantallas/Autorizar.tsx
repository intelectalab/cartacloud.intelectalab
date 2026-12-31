import { useState } from 'react';
import { Hoja } from '../componentes/Hoja';
import { Personas } from '../componentes/Personas';
import { Pin } from '../componentes/Pin';
import type { Autorizacion, Usuario } from '../datos/tipos';
import { useFoto, useHacer, usePersona } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import { autorizar } from '../operaciones/sesion';

export function Autorizar({
  titulo,
  capacidad,
  objetoTipo,
  objetoId,
  alAutorizar,
  alCerrar,
}: {
  titulo: string;
  capacidad: string;
  objetoTipo: string;
  objetoId: string;
  alAutorizar: (autorizacion: Autorizacion) => void;
  alCerrar: () => void;
}) {
  const { carta } = useFoto();
  const yo = usePersona();
  const { hacer, ocupado } = useHacer();
  const [elegida, setElegida] = useState<Usuario | null>(null);
  const [problema, setProblema] = useState<string | null>(null);
  const pueden = carta.usuario.filter(
    ({ id, capacidades, autorizaLoPropio, pinHash }) =>
      pinHash !== null &&
      capacidades.includes(capacidad) &&
      (id !== yo.id || autorizaLoPropio.includes(capacidad)),
  );
  return (
    <Hoja titulo={elegida ? `PIN de ${elegida.nombre}` : titulo} alCerrar={alCerrar}>
      {elegida === null ? (
        <>
          <p className="tenue">
            {pueden.length === 0
              ? 'Nadie en este local puede autorizarlo. Revisa los permisos en el panel.'
              : '¿Quién autoriza?'}
          </p>
          <Personas personas={pueden} alElegir={setElegida} />
        </>
      ) : (
        <Pin
          aceptar="Autorizar"
          ocupado={ocupado}
          problema={problema}
          alAceptar={async (pin) => {
            setProblema(null);
            const autorizacion = await hacer(
              (puesto) =>
                autorizar(puesto, {
                  usuarioId: elegida.id,
                  pin,
                  capacidad,
                  solicitadoPor: yo.id,
                  objetoTipo,
                  objetoId,
                }),
              (motivo) => {
                setProblema(mensajeDe(motivo));
                return true;
              },
            );
            if (autorizacion) alAutorizar(autorizacion);
          }}
        />
      )}
    </Hoja>
  );
}

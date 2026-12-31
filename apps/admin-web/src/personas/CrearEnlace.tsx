import { Clock3, Link2Off, LogOut, Mail, ShieldOff } from 'lucide-react';
import { useId, useState, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { Campo } from '../formulario/Campo';
import type { Persona } from './tipos';

const CORREO = {
  clave: 'correo',
  etiqueta: 'Correo',
  tipo: 'texto',
  obligatorio: true,
  maximo: 254,
} as const;
const EFECTOS = [
  { icono: Clock3, texto: 'Vence en 48 horas' },
  { icono: Link2Off, texto: 'Anula el enlace anterior' },
];
const EFECTOS_AL_USARLO = [
  { icono: LogOut, texto: 'Al usarlo, se cierran sus sesiones' },
  { icono: ShieldOff, texto: 'Al usarlo, se quita su verificación en dos pasos' },
];

export function CrearEnlace({ persona, alCerrar }: { persona: Persona; alCerrar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const id = useId();
  const [correo, setCorreo] = useState(persona.correo ?? '');
  const [enlace, setEnlace] = useState<string | null>(null);
  const [porCorreo, setPorCorreo] = useState(false);
  const motivo = enviando
    ? 'Creando el enlace'
    : /^\S+@\S+\.\S+$/.test(correo.trim())
      ? null
      : 'Escribe un correo válido';
  const efectos = persona.correo === null ? EFECTOS : [...EFECTOS, ...EFECTOS_AL_USARLO];

  const crear = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const hecho = await enviar('crear', `${RUTAS.usuarios.ruta}/${String(persona.id)}/acceso`, {
      correo: correo.trim(),
    });
    if (hecho === null) return;
    const respuesta = hecho.respuesta as { enlace: string; por_correo?: boolean };
    setPorCorreo(respuesta.por_correo === true);
    setEnlace(`${location.origin}/crear-contrasena#${respuesta.enlace}`);
  };

  return (
    <PanelLateral
      titulo={`Acceso de ${persona.nombre}`}
      alCerrar={alCerrar}
      pie={
        enlace === null ? (
          <>
            <Boton onClick={alCerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={motivo}
              onClick={() => {
                document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
              }}
            >
              Crear enlace
            </Boton>
          </>
        ) : (
          <Boton variante="principal" onClick={alCerrar}>
            Listo
          </Boton>
        )
      }
    >
      {enlace === null ? (
        <form
          id={id}
          className="pasos-con-codigo"
          noValidate
          onSubmit={(evento) => {
            void crear(evento);
          }}
        >
          <AvisoDeProblema problema={problema} />
          <Campo
            campo={CORREO}
            valor={correo}
            error={problema?.campos['correo']}
            bloqueo={persona.correo === null ? undefined : 'Ya tiene acceso con este correo'}
            alCambiar={(valor) => {
              setCorreo(String(valor));
            }}
          />
          <ul className="renglones">
            {efectos.map(({ icono: Icono, texto }) => (
              <li key={texto}>
                <span className="renglon-icono">
                  <Icono size={19} aria-hidden />
                </span>
                {texto}
              </li>
            ))}
          </ul>
        </form>
      ) : (
        <div className="pasos-con-codigo">
          <h3>Cópialo ahora: no se vuelve a mostrar</h3>
          <ParaCopiar nombre="Enlace de acceso" texto={enlace} />
          <ul className="renglones">
            <li>
              <span className="renglon-icono">
                <Mail size={19} aria-hidden />
              </span>
              {porCorreo
                ? `También se lo enviamos a ${correo.trim()}`
                : `Envíaselo solo a ${persona.nombre}`}
            </li>
            <li>
              <span className="renglon-icono">
                <Clock3 size={19} aria-hidden />
              </span>
              Vence en 48 horas
            </li>
          </ul>
        </div>
      )}
    </PanelLateral>
  );
}

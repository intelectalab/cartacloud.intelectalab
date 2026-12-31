import { CampoDeAcceso } from '@panel/acceso/CampoDeAcceso';
import { useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { AvisoDeProblema } from '@panel/componentes/AvisoDeProblema';
import { Boton } from '@panel/componentes/Boton';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { Campo } from '@panel/formulario/Campo';
import type { DefinicionDeCampo } from '@panel/formulario/campos';
import { EyeOff, KeyRound, MailCheck } from 'lucide-react';
import { useState } from 'react';
import { MODOS, PUERTOS, type Vista } from './conexion';

const REMITENTE: readonly DefinicionDeCampo[] = [
  {
    clave: 'remitente',
    etiqueta: 'Correo que envía',
    tipo: 'texto',
    obligatorio: true,
    maximo: 254,
    ayuda: 'Su dominio debe estar verificado en Elastic Email.',
  },
  {
    clave: 'nombre',
    etiqueta: 'Nombre que verán',
    tipo: 'texto',
    obligatorio: true,
    maximo: 80,
  },
  {
    clave: 'correo_de_prueba',
    etiqueta: 'Enviar la prueba a',
    tipo: 'texto',
    obligatorio: true,
    maximo: 254,
    ayuda: 'En el plan gratuito, solo llega al correo de tu cuenta de Elastic Email.',
  },
];

const POR_SMTP: readonly DefinicionDeCampo[] = [
  {
    clave: 'usuario',
    etiqueta: 'Usuario SMTP',
    tipo: 'texto',
    obligatorio: true,
    maximo: 254,
    mitad: true,
  },
  {
    clave: 'puerto',
    etiqueta: 'Puerto',
    tipo: 'lista',
    opciones: PUERTOS,
    obligatorio: true,
    mitad: true,
  },
];

export function Conectar({
  vista: { conexion, mi_correo: miCorreo },
  alCerrar,
  alTerminar,
}: {
  vista: Vista;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [secreto, setSecreto] = useState('');
  const [datos, setDatos] = useState<Record<string, string>>({
    modo: conexion?.modo ?? 'api',
    usuario: conexion?.usuario ?? '',
    puerto: String(conexion?.puerto ?? 587),
    remitente: conexion?.remitente ?? '',
    nombre: conexion?.nombre ?? '',
    correo_de_prueba: miCorreo,
  });
  const de = (clave: string) => (datos[clave] ?? '').trim();
  const smtp = de('modo') === 'smtp';
  const campos = smtp ? [...POR_SMTP, ...REMITENTE] : REMITENTE;
  const conserva =
    conexion?.sirve === true &&
    conexion.modo === de('modo') &&
    (!smtp || conexion.usuario === de('usuario'));
  const falta = enviando
    ? 'Enviando el correo de prueba'
    : secreto.trim() === '' && !conserva
      ? smtp
        ? 'Escribe la contraseña'
        : 'Pega la clave'
      : campos.some(({ clave }) => de(clave) === '')
        ? 'Completa los datos'
        : null;
  const elegido = MODOS.find(({ valor }) => valor === de('modo'));

  const guardar = async () => {
    if (falta !== null) return;
    const hecho = await enviar('crear', `${RUTAS.correo.ruta}/conexion`, {
      modo: de('modo'),
      ...(secreto.trim() === '' ? {} : { secreto: secreto.trim() }),
      ...(smtp ? { usuario: de('usuario'), puerto: Number(de('puerto')) } : {}),
      remitente: de('remitente'),
      nombre: de('nombre'),
      correo_de_prueba: de('correo_de_prueba'),
    });
    if (hecho === null) return;
    setSecreto('');
    avisar('bien', `Elastic Email aceptó la prueba. Revisa ${de('correo_de_prueba')}`);
    alTerminar();
  };

  const notas = [
    { icono: MailCheck, texto: 'Se envía un correo de prueba. Si falla, no se guarda nada' },
    {
      icono: EyeOff,
      texto: conserva
        ? 'Deja vacío el secreto para conservar el que ya está guardado'
        : 'Queda cifrada y no se vuelve a mostrar',
    },
  ];
  const conCampo = Object.keys(problema?.campos ?? {}).length > 0;

  return (
    <PanelLateral
      titulo="Conectar Elastic Email"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={falta}
            onClick={() => {
              void guardar();
            }}
          >
            Probar y guardar
          </Boton>
        </>
      }
    >
      <form
        className="campos"
        noValidate
        onSubmit={(evento) => {
          evento.preventDefault();
          void guardar();
        }}
      >
        <AvisoDeProblema problema={conCampo ? null : problema} />
        <Campo
          campo={{
            clave: 'modo',
            etiqueta: 'Cómo se conecta',
            tipo: 'lista',
            opciones: MODOS,
            obligatorio: true,
            ...(elegido === undefined ? {} : { ayuda: elegido.explica }),
          }}
          valor={de('modo')}
          alCambiar={(modo) => {
            setDatos({ ...datos, modo: String(modo) });
            setSecreto('');
          }}
        />
        <CampoDeAcceso
          nombre={smtp ? 'Contraseña SMTP' : 'Clave API'}
          icono={KeyRound}
          tipo="password"
          completar="off"
          valor={secreto}
          alCambiar={setSecreto}
          error={problema?.campos['secreto']}
        />
        {campos.map((campo) => (
          <Campo
            key={campo.clave}
            campo={campo}
            valor={datos[campo.clave] ?? ''}
            error={problema?.campos[campo.clave]}
            alCambiar={(valor) => {
              setDatos({ ...datos, [campo.clave]: String(valor) });
            }}
          />
        ))}
      </form>
      <ul className="renglones">
        {notas.map(({ icono: Icono, texto }) => (
          <li key={texto}>
            <span className="renglon-icono">
              <Icono size={19} aria-hidden />
            </span>
            <span>{texto}</span>
          </li>
        ))}
      </ul>
    </PanelLateral>
  );
}

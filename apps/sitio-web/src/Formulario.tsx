import { Check, Loader } from 'lucide-react';
import { useId, useState, type SubmitEvent } from 'react';
import { useLocation, useSearchParams } from 'react-router';
import { Ir } from './Ir';
import { useSitio } from './datos';
import { hay } from './util';

const LOCALES = [
  { valor: '1', nombre: 'Uno' },
  { valor: '2-4', nombre: '2 a 4' },
  { valor: '5+', nombre: '5 o más' },
  { valor: 'aun_no', nombre: 'Aún no abro' },
];
const ERROR_GENERAL = 'No pudimos guardar tus datos. Revisa tu conexión e inténtalo de nuevo.';

type Errores = Record<string, string>;

function Dato({
  nombre,
  clave,
  error,
  opcional,
  ...otros
}: {
  nombre: string;
  clave: string;
  error?: string | undefined;
  opcional?: boolean;
  type?: string;
  autoComplete?: string;
  maxLength?: number;
}) {
  const id = useId();
  return (
    <div className="dato">
      <label htmlFor={id}>
        {nombre}
        {opcional && <small>Opcional</small>}
      </label>
      <input
        id={id}
        name={clave}
        aria-invalid={error !== undefined || undefined}
        aria-describedby={error === undefined ? undefined : `${id}-error`}
        {...otros}
      />
      {error !== undefined && (
        <p id={`${id}-error`} className="dato-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}

function Opciones({
  nombre,
  clave,
  opciones,
  inicial,
}: {
  nombre: string;
  clave: string;
  opciones: readonly { valor: string; nombre: string }[];
  inicial?: string | null;
}) {
  return (
    <fieldset className="opciones">
      <legend>{nombre}</legend>
      <div>
        {opciones.map((opcion) => (
          <label key={opcion.valor}>
            <input
              type="radio"
              name={clave}
              value={opcion.valor}
              defaultChecked={opcion.valor === inicial}
            />
            <span>{opcion.nombre}</span>
          </label>
        ))}
      </div>
    </fieldset>
  );
}

function Casilla({ clave, children, error }: { clave: string; children: string; error?: string }) {
  return (
    <div>
      <label className="casilla">
        <input type="checkbox" name={clave} />
        <i aria-hidden>
          <Check size={14} strokeWidth={3} />
        </i>
        <span>{children}</span>
      </label>
      {error !== undefined && (
        <p className="dato-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}

function revisar(datos: Record<string, unknown>): Errores {
  const errores: Errores = {};
  if (datos['nombre'] === null) errores['nombre'] = 'Escribe tu nombre.';
  if (!/^\+?\d{9,15}$/.test(String(datos['telefono'])))
    errores['telefono'] = 'Escribe un teléfono de 9 cifras.';
  if (datos['consentimiento_contacto'] !== true)
    errores['consentimiento_contacto'] = 'Marca esta casilla para que podamos llamarte.';
  return errores;
}

export function Formulario({ origen }: { origen: string }) {
  const { datos } = useSitio();
  const { pathname } = useLocation();
  const [parametros] = useSearchParams();
  const [errores, setErrores] = useState<Errores>({});
  const [estado, setEstado] = useState<'listo' | 'enviando' | 'enviado' | 'error'>('listo');
  const planes = (datos.ajustes?.planes ?? []).flatMap(({ nombre }) =>
    hay(nombre) ? [{ valor: nombre, nombre }] : [],
  );

  const enviar = async (evento: SubmitEvent<HTMLFormElement>) => {
    evento.preventDefault();
    if (estado === 'enviando') return;
    const formulario = new FormData(evento.currentTarget);
    const texto = (clave: string) => {
      const valor = formulario.get(clave);
      return typeof valor === 'string' && valor.trim() !== '' ? valor.trim() : null;
    };
    const cuerpo = {
      nombre: texto('nombre'),
      telefono: (texto('telefono') ?? '').replace(/[\s()-]/g, ''),
      correo: texto('correo'),
      local_nombre: texto('local_nombre'),
      locales: texto('locales'),
      plan_interes: texto('plan_interes'),
      mensaje: texto('mensaje'),
      sitio_web: texto('sitio_web'),
      origen,
      pagina_origen: pathname,
      consentimiento_contacto: formulario.has('consentimiento_contacto'),
      consentimiento_marketing: formulario.has('consentimiento_marketing'),
    };
    const encontrados = revisar(cuerpo);
    setErrores(encontrados);
    if (Object.keys(encontrados).length > 0) {
      setEstado('listo');
      return;
    }
    setEstado('enviando');
    try {
      const respuesta = await fetch('/v1/prospectos', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(cuerpo),
      });
      if (respuesta.status === 202) {
        setEstado('enviado');
        return;
      }
      const problema = (await respuesta.json().catch(() => ({}))) as {
        campos?: Errores;
        detalle?: string;
      };
      setErrores(problema.campos ?? { general: problema.detalle ?? ERROR_GENERAL });
      setEstado('error');
    } catch {
      setErrores({ general: ERROR_GENERAL });
      setEstado('error');
    }
  };

  if (estado === 'enviado') {
    return (
      <div className="enviado" role="status">
        <span>
          <Check size={30} aria-hidden />
        </span>
        <h3>Ya tenemos tus datos</h3>
        <p>Te contactaremos para coordinar la demo. Ten a la mano tu carta con precios.</p>
      </div>
    );
  }
  return (
    <form
      className="formulario"
      noValidate
      onSubmit={(evento) => {
        void enviar(evento);
      }}
    >
      <Dato
        nombre="Tu nombre"
        clave="nombre"
        autoComplete="name"
        maxLength={120}
        error={errores['nombre']}
      />
      <Dato
        nombre="Teléfono o WhatsApp"
        clave="telefono"
        type="tel"
        autoComplete="tel"
        maxLength={20}
        error={errores['telefono']}
      />
      <Dato
        nombre="Correo"
        clave="correo"
        type="email"
        autoComplete="email"
        maxLength={200}
        opcional
        error={errores['correo']}
      />
      <Dato
        nombre="Nombre de tu local"
        clave="local_nombre"
        autoComplete="organization"
        maxLength={120}
        opcional
      />
      <Opciones nombre="¿Cuántos locales tienes?" clave="locales" opciones={LOCALES} />
      {planes.length > 0 && (
        <Opciones
          nombre="¿Qué plan te interesa?"
          clave="plan_interes"
          opciones={planes}
          inicial={parametros.get('plan')}
        />
      )}
      <div className="dato dato-ancho">
        <label htmlFor="mensaje">
          ¿Qué te complica más hoy?<small>Opcional</small>
        </label>
        <textarea id="mensaje" name="mensaje" rows={3} maxLength={2000} />
      </div>
      <input
        className="trampa"
        name="sitio_web"
        tabIndex={-1}
        autoComplete="off"
        aria-hidden="true"
      />
      <div className="dato-ancho permisos">
        <Casilla
          clave="consentimiento_contacto"
          {...(errores['consentimiento_contacto'] === undefined
            ? {}
            : { error: errores['consentimiento_contacto'] })}
        >
          Acepto que me contacten para coordinar la demo
        </Casilla>
        <Casilla clave="consentimiento_marketing">Quiero recibir novedades y consejos</Casilla>
        <p className="aclaracion">
          Lee cómo cuidamos tus datos en la{' '}
          <Ir destino="/legal/privacidad">política de privacidad</Ir>.
        </p>
      </div>
      {errores['general'] !== undefined && (
        <p className="dato-error dato-ancho" role="alert">
          {errores['general']}
        </p>
      )}
      <button
        type="submit"
        className="boton boton-fuerte dato-ancho"
        disabled={estado === 'enviando'}
      >
        {estado === 'enviando' && <Loader className="gira" size={18} aria-hidden />}
        {estado === 'enviando' ? 'Enviando' : 'Quiero mi demo'}
      </button>
    </form>
  );
}

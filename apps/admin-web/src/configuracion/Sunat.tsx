import { CircleAlert, CircleCheck, KeyRound, ShieldOff, Upload, User } from 'lucide-react';
import { useId, useState, type SubmitEvent } from 'react';
import { CampoDeAcceso } from '../acceso/CampoDeAcceso';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { PanelLateral } from '../componentes/Dialogo';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta } from '../util/formato';

type Situacion =
  'sin_datos' | 'certificado_vencido' | 'clave_rechazada' | 'apagado' | 'por_vencer' | 'encendido';

interface Estado {
  ambiente: 'pruebas' | 'produccion' | null;
  situacion: Situacion;
  ruc: string;
  pendientes: number;
  detenidos: number;
  atrasados: number;
  credencial: {
    titular: string;
    usuario_sol: string;
    vigente_hasta: string;
    clave_comprobada_en: string | null;
    clave_rechazada_en: string | null;
    guardada_en: string;
    guardada_por: string | null;
  } | null;
}

const SITUACIONES: Record<Situacion, { titulo: string; detalle: string; bien: boolean }> = {
  sin_datos: {
    titulo: 'El envío está apagado',
    detalle: 'Falta tu certificado digital y tu clave SOL. Tus comprobantes se guardan y esperan.',
    bien: false,
  },
  certificado_vencido: {
    titulo: 'Tu certificado venció',
    detalle: 'Sube el nuevo para volver a enviar. Tus comprobantes se guardan y esperan.',
    bien: false,
  },
  clave_rechazada: {
    titulo: 'SUNAT no acepta tu clave SOL',
    detalle: 'Escríbela de nuevo. El envío está detenido hasta entonces.',
    bien: false,
  },
  apagado: {
    titulo: 'El envío está apagado',
    detalle: 'Tus datos están guardados, pero todavía no se probaron con SUNAT.',
    bien: false,
  },
  por_vencer: {
    titulo: 'El envío está encendido',
    detalle: 'Tu certificado vence pronto. Pide el nuevo con tiempo.',
    bien: false,
  },
  encendido: {
    titulo: 'El envío está encendido',
    detalle: 'Tus comprobantes se envían solos.',
    bien: true,
  },
};

const RUTA = `${RUTAS.sunat.ruta}/credencial`;
const TAMANO_MAXIMO = 60_000;

function enBase64(archivo: File): Promise<string> {
  return new Promise((listo, fallo) => {
    const lector = new FileReader();
    lector.onload = () => {
      const leido = lector.result;
      listo(typeof leido === 'string' ? leido.replace(/^[^,]*,/, '') : '');
    };
    lector.onerror = () => {
      fallo(new Error('No se pudo leer el archivo'));
    };
    lector.readAsDataURL(archivo);
  });
}

function Ingresar({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: () => void }) {
  const id = useId();
  const { enviar, enviando, problema } = useEnvio();
  const [archivo, setArchivo] = useState<{ nombre: string; contenido: string } | null>(null);
  const [contrasena, setContrasena] = useState('');
  const [usuario, setUsuario] = useState('');
  const [clave, setClave] = useState('');
  const [error, setError] = useState<string | null>(null);
  const falta = archivo === null || [contrasena, usuario, clave].some((dato) => dato === '');
  const motivo = enviando ? 'Comprobando' : falta ? 'Completa los cuatro datos' : null;
  const elegir = async (elegido: File | undefined) => {
    if (elegido === undefined) return;
    setError(null);
    if (elegido.size > TAMANO_MAXIMO) {
      setError('Ese archivo es muy grande. Elige tu certificado, termina en .pfx o .p12.');
      return;
    }
    try {
      setArchivo({ nombre: elegido.name, contenido: await enBase64(elegido) });
    } catch {
      setError('No se pudo leer el archivo. Vuelve a elegirlo.');
    }
  };
  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const hecho = await enviar('crear', RUTA, {
      certificado: archivo?.contenido,
      contrasena,
      usuario_sol: usuario.trim(),
      clave_sol: clave,
    });
    if (hecho !== null) alTerminar();
  };
  const errorDelArchivo = error ?? problema?.campos['certificado'];
  return (
    <PanelLateral
      titulo="Datos de SUNAT"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
            }}
          >
            Guardar
          </Boton>
        </>
      }
    >
      <form
        id={id}
        className="campos"
        noValidate
        onSubmit={(evento) => {
          void guardar(evento);
        }}
      >
        <AvisoDeProblema problema={problema} />
        <p>Se guardan cifrados y no se vuelven a mostrar.</p>
        <div className="campo">
          <div className="campo-nombre">
            <span>Certificado digital</span>
          </div>
          <span className="subir">
            <label className="boton boton-secundario" htmlFor={`${id}-archivo`}>
              <Upload size={17} aria-hidden />
              {archivo?.nombre ?? 'Elegir certificado'}
            </label>
            <input
              id={`${id}-archivo`}
              type="file"
              className="solo-lector"
              accept=".pfx,.p12"
              onChange={(evento) => {
                void elegir(evento.target.files?.[0]);
                evento.target.value = '';
              }}
            />
          </span>
          {errorDelArchivo !== undefined && (
            <p className="campo-error" role="alert">
              {errorDelArchivo}
            </p>
          )}
        </div>
        <CampoDeAcceso
          nombre="Contraseña del certificado"
          icono={KeyRound}
          tipo="password"
          completar="off"
          valor={contrasena}
          error={problema?.campos['contrasena']}
          alCambiar={setContrasena}
        />
        <CampoDeAcceso
          nombre="Usuario SOL secundario"
          icono={User}
          completar="off"
          valor={usuario}
          error={problema?.campos['usuario_sol']}
          alCambiar={setUsuario}
        />
        <CampoDeAcceso
          nombre="Clave de ese usuario"
          icono={KeyRound}
          tipo="password"
          completar="off"
          valor={clave}
          error={problema?.campos['clave_sol']}
          alCambiar={setClave}
        />
      </form>
    </PanelLateral>
  );
}

function Contenido({ estado, recargar }: { estado: Estado; recargar: () => void }) {
  const [abierto, setAbierto] = useState<'ingresar' | 'retirar' | null>(null);
  const avisar = useAvisar();
  const { titulo, detalle, bien } = SITUACIONES[estado.situacion];
  const { credencial } = estado;
  const Icono = bien ? CircleCheck : CircleAlert;
  const cerrar = () => {
    setAbierto(null);
  };
  return (
    <>
      <ul className="renglones">
        <li>
          <span className="renglon-icono">
            <Icono size={19} aria-hidden />
          </span>
          <span className="recortado">
            {titulo}
            <small>{detalle}</small>
          </span>
        </li>
      </ul>
      <dl className="datos">
        <div>
          <dt>RUC</dt>
          <dd>{estado.ruc}</dd>
        </div>
        <div>
          <dt>Por enviar</dt>
          <dd>{estado.pendientes}</dd>
        </div>
        {estado.detenidos > 0 && (
          <div>
            <dt>Detenidos</dt>
            <dd>{estado.detenidos}</dd>
          </div>
        )}
        {estado.ambiente === 'pruebas' && (
          <div>
            <dt>Ambiente</dt>
            <dd>De pruebas: no tiene validez tributaria</dd>
          </div>
        )}
        {credencial !== null && (
          <>
            <div>
              <dt>Certificado de</dt>
              <dd>{credencial.titular}</dd>
            </div>
            <div>
              <dt>Vence</dt>
              <dd>{fechaCorta(credencial.vigente_hasta)}</dd>
            </div>
            <div>
              <dt>Usuario SOL</dt>
              <dd>{credencial.usuario_sol}</dd>
            </div>
            <div>
              <dt>Clave SOL</dt>
              <dd>
                {credencial.clave_comprobada_en === null
                  ? 'Guardada, sin comprobar'
                  : `Comprobada el ${fechaCorta(credencial.clave_comprobada_en)}`}
              </dd>
            </div>
            <div>
              <dt>Guardado</dt>
              <dd>
                {[fechaCorta(credencial.guardada_en), credencial.guardada_por]
                  .filter((parte) => parte !== null)
                  .join(', ')}
              </dd>
            </div>
          </>
        )}
      </dl>
      <div className="acciones-varias">
        <Boton
          icono={Upload}
          variante="principal"
          onClick={() => {
            setAbierto('ingresar');
          }}
        >
          {credencial === null ? 'Ingresar datos' : 'Reemplazar'}
        </Boton>
        {credencial !== null && (
          <Boton
            icono={ShieldOff}
            onClick={() => {
              setAbierto('retirar');
            }}
          >
            Retirar
          </Boton>
        )}
      </div>
      {abierto === 'ingresar' && (
        <Ingresar
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            avisar('bien', 'Tus datos de SUNAT quedaron guardados.');
            recargar();
          }}
        />
      )}
      {abierto === 'retirar' && (
        <ConfirmarConMotivo
          titulo="Retirar datos de SUNAT"
          aceptar="Retirar"
          ruta={`${RUTA}/retiro`}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            avisar('bien', 'Se retiraron tus datos y el envío quedó apagado.');
            recargar();
          }}
        >
          El certificado y la clave se borran, y el envío se apaga.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function Sunat() {
  const consulta = useConsulta<Estado>('sunat');
  return (
    <Tarjeta
      titulo="SUNAT"
      explica="Con tu certificado digital y un usuario SOL secundario, tus comprobantes se envían solos."
    >
      <SegunConsulta consulta={consulta} espera="El estado de tu envío aparecerá aquí">
        {(estado) => (
          <Contenido
            estado={estado}
            recargar={() => {
              if (consulta.tipo === 'lista') consulta.recargar();
            }}
          />
        )}
      </SegunConsulta>
    </Tarjeta>
  );
}

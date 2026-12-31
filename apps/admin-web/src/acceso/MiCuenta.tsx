import { LogOut, Mail, ShieldAlert, ShieldCheck, Store, UserCog } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import { clases } from '../util/clases';
import { Iniciales } from './Iniciales';
import { useSalir } from './salir';
import {
  ActivarSegundoFactor,
  QuitarSegundoFactor,
  RUTA_DEL_SEGUNDO_FACTOR,
  type Preparado,
} from './SegundoFactor';

export function MiCuenta() {
  const sesion = useSesion();
  const { salir, saliendo } = useSalir();
  const [abierto, setAbierto] = useState<'quitar' | Preparado | null>(null);
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    sesion.recargar();
  };
  const activa = sesion.segundoFactor;
  const preparar = async () => {
    const hecho = await enviar('crear', RUTA_DEL_SEGUNDO_FACTOR, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho !== null) setAbierto(hecho.respuesta as Preparado);
  };
  const datos = [
    { icono: Mail, nombre: 'Correo', valor: sesion.correo },
    { icono: UserCog, nombre: 'Rol', valor: sesion.rol ?? 'Sin rol asignado' },
    {
      icono: Store,
      nombre: 'Locales',
      valor: sesion.locales.map(({ nombre }) => nombre).join(', ') || 'Sin locales asignados',
    },
  ];
  return (
    <div className="bloques">
      <section className="tarjeta">
        <div className="tarjeta-cabeza cuenta-persona">
          <Iniciales nombre={sesion.nombre} />
          <h2>{sesion.nombre}</h2>
        </div>
        <ul className="tarjeta-cuerpo renglones">
          {datos.map(({ icono: Icono, nombre, valor }) => (
            <li key={nombre}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              <span>
                <small>{nombre}</small>
                {valor}
              </span>
            </li>
          ))}
        </ul>
      </section>
      <Tarjeta titulo="Seguridad">
        <ul className="renglones">
          <li className={clases(!activa && 'renglon-apagado')}>
            <span className="renglon-icono">
              {activa ? (
                <ShieldCheck size={19} aria-hidden />
              ) : (
                <ShieldAlert size={19} aria-hidden />
              )}
            </span>
            <span>
              Verificación en dos pasos
              <small>
                {activa
                  ? 'Activa: pide un código de tu celular'
                  : 'Protege tu cuenta con tu celular'}
              </small>
            </span>
            <Boton
              variante={activa ? 'secundario' : 'principal'}
              motivo={enviando ? 'Preparando tu código' : null}
              onClick={() => {
                if (activa) setAbierto('quitar');
                else void preparar();
              }}
            >
              {activa ? 'Desactivar' : 'Activar'}
            </Boton>
          </li>
          <li>
            <span className="renglon-icono">
              <LogOut size={19} aria-hidden />
            </span>
            <span>Sesión en este navegador</span>
            <Boton
              motivo={saliendo ? 'Cerrando sesión' : null}
              onClick={() => {
                void salir();
              }}
            >
              Cerrar sesión
            </Boton>
          </li>
        </ul>
      </Tarjeta>
      {abierto === 'quitar' && <QuitarSegundoFactor alCerrar={cerrar} alTerminar={terminar} />}
      {abierto !== null && abierto !== 'quitar' && (
        <ActivarSegundoFactor preparado={abierto} alCerrar={cerrar} alTerminar={terminar} />
      )}
    </div>
  );
}

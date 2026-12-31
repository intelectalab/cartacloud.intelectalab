import { KeyRound, LogIn, ShieldCheck } from 'lucide-react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { Tarjeta } from '../componentes/Tarjeta';
import { clases } from '../util/clases';
import type { Persona } from './tipos';

const SEGUN_ROL = { valor: 'rol', nombre: 'Según su rol' };
const AJUSTES = [
  {
    clave: 'pide_pin',
    nombre: 'PIN para entrar a la caja',
    icono: LogIn,
    opciones: [
      SEGUN_ROL,
      { valor: 'si', nombre: 'Lo necesita' },
      { valor: 'no', nombre: 'No lo necesita' },
    ],
  },
  {
    clave: 'autoriza_lo_propio',
    nombre: 'Autorizarse por su cuenta',
    icono: ShieldCheck,
    opciones: [
      SEGUN_ROL,
      { valor: 'si', nombre: 'Puede' },
      { valor: 'no', nombre: 'Debe hacerlo otra persona' },
    ],
  },
] as const;

const aValor = (ajuste: boolean | null) => (ajuste === null ? 'rol' : ajuste ? 'si' : 'no');

export function PinYAutorizaciones({
  persona,
  inactiva,
  propia,
  alPonerPin,
  recargar,
}: {
  persona: Persona;
  inactiva: string | null;
  propia: string | null;
  alPonerPin: () => void;
  recargar: () => void;
}) {
  const avisar = useAvisar();
  const { enviar, enviando } = useEnvio();
  const bloqueo = inactiva ?? propia;

  const cambiar = async (clave: string, valor: string) => {
    const hecho = await enviar(
      'modificar',
      `${RUTAS.usuarios.ruta}/${String(persona.id)}`,
      { [clave]: valor === 'rol' ? null : valor === 'si' },
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) return;
    avisar('bien', `Se guardó el ajuste de ${persona.nombre}.`);
    recargar();
  };

  return (
    <Tarjeta
      titulo="PIN y autorizaciones"
      explica="Cada rol tiene su ajuste. Aquí puedes hacer una excepción para esta persona. Para autorizar en el equipo de otra persona siempre se pide el PIN."
    >
      <ul className="renglones">
        <li className={clases(!persona.tiene_pin && 'renglon-apagado')}>
          <span className="renglon-icono">
            <KeyRound size={19} aria-hidden />
          </span>
          <span>{persona.tiene_pin ? 'Tiene PIN' : 'Todavía no tiene PIN'}</span>
          <Boton
            variante={persona.tiene_pin ? 'secundario' : 'principal'}
            motivo={inactiva}
            onClick={alPonerPin}
          >
            {persona.tiene_pin ? 'Cambiar PIN' : 'Crear PIN'}
          </Boton>
        </li>
        {AJUSTES.map(({ clave, nombre, icono: Icono, opciones }) => {
          const valor = aValor(persona[clave]);
          return (
            <li key={clave}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              <span>{nombre}</span>
              {bloqueo === null && !enviando ? (
                <ListaDesplegable
                  compacta
                  nombre={nombre}
                  valor={valor}
                  opciones={opciones}
                  alElegir={(nuevo) => {
                    if (nuevo !== valor) void cambiar(clave, nuevo);
                  }}
                />
              ) : (
                <Boton variante="tenue" motivo={bloqueo ?? 'Guardando'}>
                  {opciones.find((opcion) => opcion.valor === valor)?.nombre}
                </Boton>
              )}
            </li>
          );
        })}
      </ul>
    </Tarjeta>
  );
}

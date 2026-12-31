import { useState } from 'react';
import { clases } from '../util/clases';
import { Boton } from './Boton';
import { Teclado } from './Teclado';

const LARGO_MINIMO = 4;
const LARGO_MAXIMO = 6;

export function Pin({
  aceptar,
  ocupado,
  problema,
  alAceptar,
}: {
  aceptar: string;
  ocupado: boolean;
  problema: string | null;
  alAceptar: (pin: string) => Promise<void>;
}) {
  const [pin, setPin] = useState('');
  const motivo = ocupado
    ? 'Revisando el PIN'
    : pin.length < LARGO_MINIMO
      ? 'El PIN tiene de 4 a 6 números'
      : null;
  const enviar = () => {
    if (motivo !== null) return;
    void alAceptar(pin).then(() => {
      setPin('');
    });
  };
  return (
    <div className="pin">
      <div
        key={problema}
        className={clases('pin-puntos', problema !== null && 'pin-mal')}
        role="img"
        aria-label={`${String(pin.length)} números escritos`}
      >
        {Array.from({ length: LARGO_MAXIMO }, (_, i) => (
          <i
            key={i}
            className={clases(i < pin.length && 'lleno', i >= LARGO_MINIMO && 'opcional')}
          />
        ))}
      </div>
      <p className="pin-problema" role="alert">
        {problema}
      </p>
      <Teclado
        alTeclear={(tecla) => {
          if (pin.length < LARGO_MAXIMO) setPin(`${pin}${tecla}`);
        }}
        alBorrar={() => {
          setPin(pin.slice(0, -1));
        }}
        alAceptar={enviar}
      />
      <Boton variante="principal" grande ancho motivo={motivo} onClick={enviar}>
        {aceptar}
      </Boton>
    </div>
  );
}

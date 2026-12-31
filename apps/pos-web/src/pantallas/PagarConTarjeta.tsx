import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Hoja } from '../componentes/Hoja';
import { useHacer, usePersona, useTienda } from '../estado/contexto';
import { consultarTarjeta, type SaldoDeTarjeta } from '../operaciones/tarjetas';
import { soles } from '../util/dinero';

export function PagarConTarjeta({
  faltaCent,
  usadoCent,
  alPagar,
  alCerrar,
}: {
  faltaCent: number;
  usadoCent: (codigo: string) => number;
  alPagar: (tarjeta: SaldoDeTarjeta, montoCent: number) => void;
  alCerrar: () => void;
}) {
  const { servidor } = useTienda();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [codigo, setCodigo] = useState('');
  const [tarjeta, setTarjeta] = useState<SaldoDeTarjeta | null>(null);
  const saldoCent = tarjeta === null ? 0 : tarjeta.saldoCent - usadoCent(tarjeta.codigo);
  const montoCent = Math.min(saldoCent, faltaCent);
  return (
    <Hoja
      titulo="Tarjeta de regalo"
      alCerrar={alCerrar}
      pie={
        tarjeta === null ? (
          <Boton
            variante="principal"
            grande
            ancho
            motivo={ocupado ? 'Consultando' : codigo.trim() === '' ? 'Escribe el código' : null}
            onClick={() => {
              void hacer((puesto) => consultarTarjeta(puesto, servidor, persona.id, codigo)).then(
                (hallada) => {
                  if (hallada) setTarjeta(hallada);
                },
              );
            }}
          >
            Consultar saldo
          </Boton>
        ) : (
          <Boton
            variante="principal"
            grande
            ancho
            motivo={montoCent > 0 ? null : 'La tarjeta no tiene más saldo'}
            onClick={() => {
              alPagar(tarjeta, montoCent);
            }}
          >
            Pagar {soles(montoCent)}
          </Boton>
        )
      }
    >
      <div className="formulario">
        <Campo
          nombre="Código de la tarjeta"
          valor={codigo}
          alCambiar={(nuevo) => {
            setCodigo(nuevo);
            setTarjeta(null);
          }}
          largo={40}
          enfocar
        />
        {tarjeta !== null && (
          <p role="status">
            Saldo: <strong>{soles(saldoCent)}</strong>
            {tarjeta.sinRed && '. Sin internet: el saldo se confirma al reconectar.'}
          </p>
        )}
      </div>
    </Hoja>
  );
}

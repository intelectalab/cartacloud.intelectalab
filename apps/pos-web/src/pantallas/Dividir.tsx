import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import type { Cuenta } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { dividirPorItem } from '../operaciones/cuentas';

export function Dividir({
  cuenta,
  alDividir,
  alCerrar,
}: {
  cuenta: Cuenta;
  alDividir: (nueva: Cuenta) => void;
  alCerrar: () => void;
}) {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [salen, setSalen] = useState<Record<string, number>>({});
  const elegidas = Object.values(salen).reduce((suma, cantidad) => suma + cantidad, 0);
  const total = cuenta.lineas.reduce((suma, { cantidadMil }) => suma + cantidadMil / 1000, 0);
  const motivo = ocupado
    ? 'Dividiendo'
    : elegidas === 0
      ? 'Elige los platos de la cuenta nueva'
      : elegidas === total
        ? 'Deja al menos un plato en esta cuenta'
        : null;
  return (
    <Hoja
      titulo="Pasar platos a otra cuenta"
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="principal"
          grande
          ancho
          motivo={motivo}
          onClick={() => {
            void hacer((puesto) =>
              dividirPorItem(puesto, persona.id, {
                cuentaId: cuenta.id,
                lineas: Object.entries(salen).map(([lineaId, cantidad]) => ({ lineaId, cantidad })),
              }),
            ).then((cuentas) => {
              if (cuentas) alDividir(cuentas[1]);
            });
          }}
        >
          Crear cuenta nueva
        </Boton>
      }
    >
      <p className="tenue">Para dividir en partes iguales, hazlo al cobrar.</p>
      <ul className="reparto">
        {cuenta.lineas.map(({ id, nombre, cantidadMil }) => (
          <li key={id}>
            <span>
              {nombre}
              <small>de {cantidadMil / 1000}</small>
            </span>
            <Cantidad
              nombre={nombre}
              valor={salen[id] ?? 0}
              maximo={cantidadMil / 1000}
              alCambiar={(cantidad) => {
                setSalen({ ...salen, [id]: cantidad });
              }}
            />
          </li>
        ))}
      </ul>
    </Hoja>
  );
}

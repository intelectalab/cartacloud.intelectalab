import { Gift } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Monto } from '../componentes/Monto';
import { Vacio } from '../componentes/Vacio';
import { useHacer, usePersona, useSincronizacion, useTienda } from '../estado/contexto';
import { venderTarjeta } from '../operaciones/tarjetas';
import type { TarjetaVendida } from '../sincronizacion/api';
import { aCentimos, soles } from '../util/dinero';

const MINIMO_CENT = 100;

export function VenderTarjeta({ alCerrar }: { alCerrar: () => void }) {
  const { servidor } = useTienda();
  const { enLinea } = useSincronizacion();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [texto, setTexto] = useState('');
  const [clave, setClave] = useState(() => crypto.randomUUID());
  const [vendida, setVendida] = useState<TarjetaVendida | null>(null);
  const montoCent = aCentimos(texto) ?? 0;
  if (vendida) {
    return (
      <Hoja
        titulo="Tarjeta vendida"
        alCerrar={alCerrar}
        pie={
          <Boton variante="principal" grande ancho onClick={alCerrar}>
            Listo
          </Boton>
        }
      >
        <Vacio icono={Gift} titulo={vendida.codigo}>
          Entrega este código a tu cliente. Tiene {soles(vendida.saldoCent)} y no se vuelve a
          mostrar aquí.
        </Vacio>
      </Hoja>
    );
  }
  return (
    <Hoja
      titulo="Vender tarjeta de regalo"
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="principal"
          grande
          ancho
          motivo={
            !enLinea
              ? 'Para vender una tarjeta necesitas internet'
              : ocupado
                ? 'Guardando'
                : montoCent < MINIMO_CENT
                  ? 'Escribe el monto, desde S/ 1.00'
                  : null
          }
          onClick={() => {
            void hacer((puesto) =>
              venderTarjeta(puesto, servidor, persona.id, { montoCent, clave }),
            ).then((hecha) => {
              if (hecha) setVendida(hecha);
            });
          }}
        >
          Cobrar {soles(montoCent)} en efectivo
        </Boton>
      }
    >
      <div className="formulario">
        <Monto
          nombre="Monto de la tarjeta"
          texto={texto}
          alCambiar={(nuevo) => {
            setTexto(nuevo);
            setClave(crypto.randomUUID());
          }}
        />
      </div>
    </Hoja>
  );
}

import { useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Hoja } from '../componentes/Hoja';
import { Monto } from '../componentes/Monto';
import { Segmentos } from '../componentes/Segmentos';
import type { TipoDeMovimiento } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { moverCaja } from '../operaciones/turno';
import { aCentimos, soles } from '../util/dinero';

const TIPOS = [
  { valor: 'egreso', nombre: 'Salida' },
  { valor: 'ingreso', nombre: 'Ingreso' },
] as const;

export function MoverCaja({ alCerrar }: { alCerrar: () => void }) {
  const persona = usePersona();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const [tipo, setTipo] = useState<TipoDeMovimiento>('egreso');
  const [texto, setTexto] = useState('');
  const [causa, setCausa] = useState('');
  const montoCent = aCentimos(texto) ?? 0;
  const motivo = ocupado
    ? 'Guardando'
    : montoCent === 0
      ? 'Escribe el monto'
      : causa.trim() === ''
        ? 'Escribe el motivo'
        : null;
  return (
    <Hoja
      titulo="Efectivo de la caja"
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="principal"
          grande
          ancho
          motivo={motivo}
          onClick={() => {
            void hacer((puesto) => moverCaja(puesto, persona.id, { tipo, montoCent, causa })).then(
              (hecho) => {
                if (!hecho) return;
                avisar(
                  'bien',
                  `${tipo === 'egreso' ? 'Salida' : 'Ingreso'} de ${soles(montoCent)}`,
                );
                alCerrar();
              },
            );
          }}
        >
          Guardar
        </Boton>
      }
    >
      <div className="formulario">
        <Segmentos nombre="Tipo" opciones={TIPOS} valor={tipo} alElegir={setTipo} />
        <Campo
          nombre="Motivo"
          valor={causa}
          alCambiar={setCausa}
          ejemplo="Pago del hielo"
          largo={200}
        />
        <Monto nombre="Monto" texto={texto} alCambiar={setTexto} />
      </div>
    </Hoja>
  );
}

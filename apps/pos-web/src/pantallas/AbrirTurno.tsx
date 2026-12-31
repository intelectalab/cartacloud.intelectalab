import { LockOpen } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Monto } from '../componentes/Monto';
import { Vacio } from '../componentes/Vacio';
import { useHacer, usePersona } from '../estado/contexto';
import { abrirTurno } from '../operaciones/turno';
import { aCentimos } from '../util/dinero';

export function AbrirTurno() {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [texto, setTexto] = useState('');
  if (!persona.capacidades.includes('turno.abrir')) {
    return (
      <Vacio icono={LockOpen} titulo="La caja está cerrada">
        Pide a quien maneja la caja que abra el turno.
      </Vacio>
    );
  }
  const fondo = texto === '' ? 0 : aCentimos(texto);
  const abrir = () => {
    if (fondo !== null && !ocupado) void hacer((puesto) => abrirTurno(puesto, persona.id, fondo));
  };
  return (
    <section className="abrir-turno">
      <h1>Abre el turno</h1>
      <p className="tenue">¿Con cuánto efectivo empieza la caja?</p>
      <Monto nombre="Fondo de la caja" texto={texto} alCambiar={setTexto} alAceptar={abrir} />
      <Boton
        icono={LockOpen}
        variante="principal"
        grande
        ancho
        motivo={ocupado ? 'Abriendo' : null}
        onClick={abrir}
      >
        Abrir turno
      </Boton>
    </section>
  );
}

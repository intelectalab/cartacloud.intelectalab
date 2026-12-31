import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { useEnvio, useLectura } from '../api';
import { Campo } from '../piezas/Campo';
import { Cantidad } from '../piezas/Cantidad';
import { Aviso, Espera, NoEsta } from '../piezas/Espera';
import { Marco } from '../piezas/Marco';
import { Placa } from '../piezas/Placa';
import type { Portal } from '../tipos';

const MAXIMO_DE_PERSONAS = 99;
const CADA_MS = 20_000;

export function Fila() {
  const { codigo = '' } = useParams();
  const ir = useNavigate();
  const { datos: portal, problema, volver } = useLectura<Portal>(`/enlaces/${codigo}`);
  const [personas, setPersonas] = useState(2);
  const [nombre, setNombre] = useState('');
  const [telefono, setTelefono] = useState('');
  const { datos: fila } = useLectura<{ esperando: number; estimado_min: number | null }>(
    portal?.fila ? `/enlaces/${codigo}/fila?personas=${String(personas)}` : null,
    CADA_MS,
  );
  const {
    enviar,
    enviando,
    problema: rechazo,
  } = useEnvio((respuesta) => {
    void ir(`/fila/${respuesta.seguimiento}`);
  });
  if (portal === undefined) return <Espera problema={problema} volver={volver} />;
  if (!portal.fila) return <NoEsta />;
  return (
    <Marco
      lugar={portal}
      legales={portal.legales}
      placa={fila && <Placa rotulo="Esperan" valor={fila.esperando} />}
    >
      <main className="cuerpo formulario">
        <h2>Ponte en la fila</h2>
        <form
          onSubmit={(evento) => {
            evento.preventDefault();
            const limpio = telefono.replace(/[\s-]/g, '');
            enviar(`/enlaces/${codigo}/fila`, {
              nombre: nombre.trim(),
              telefono: limpio === '' ? null : limpio,
              personas,
            });
          }}
        >
          <div className="bolsas">
            <strong>Personas</strong>
            <Cantidad
              valor={personas}
              minimo={1}
              maximo={MAXIMO_DE_PERSONAS}
              de="personas"
              alCambiar={setPersonas}
            />
          </div>
          {fila && (
            <p className="tenue">
              {fila.estimado_min === null
                ? 'Todavía no podemos calcular la espera. Consulta con el personal.'
                : `Espera aproximada: ${String(fila.estimado_min)} min.`}
            </p>
          )}
          <Campo
            nombre="Tu nombre"
            valor={nombre}
            alCambiar={setNombre}
            completar="name"
            error={rechazo?.campos['nombre']}
          />
          <Campo
            nombre="Teléfono"
            tipo="tel"
            maximo={16}
            valor={telefono}
            alCambiar={setTelefono}
            completar="tel"
            error={rechazo?.campos['telefono']}
            opcional
          />
          <button type="submit" className="accion" disabled={enviando}>
            {enviando ? 'Anotando' : 'Entrar a la fila'}
          </button>
          <Aviso problema={rechazo} />
        </form>
      </main>
    </Marco>
  );
}

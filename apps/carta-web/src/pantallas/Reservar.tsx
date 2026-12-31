import { clases } from '@panel/util/clases';
import { hoyEnLima, sumarDias } from '@panel/util/fechas';
import { useState } from 'react';
import { useNavigate, useParams } from 'react-router';
import { useEnvio, useLectura } from '../api';
import { Campo } from '../piezas/Campo';
import { Cantidad } from '../piezas/Cantidad';
import { Aviso, Espera, NoEsta } from '../piezas/Espera';
import { Marco } from '../piezas/Marco';
import type { Portal } from '../tipos';

const DIAS_A_LA_VISTA = 14;
const MAXIMO_DE_PERSONAS = 99;
const corto = new Intl.DateTimeFormat('es-PE', { timeZone: 'UTC', weekday: 'short' });
const largo = new Intl.DateTimeFormat('es-PE', { timeZone: 'UTC', day: 'numeric', month: 'short' });
const comoFecha = (dia: string) => new Date(`${dia}T00:00:00Z`);

interface Horas {
  ambientes: { ambiente_id: number; nombre: string; horas: string[] }[];
}

export function Reservar() {
  const { codigo = '' } = useParams();
  const ir = useNavigate();
  const hoy = hoyEnLima();
  const { datos: portal, problema, volver } = useLectura<Portal>(`/enlaces/${codigo}`);
  const [fecha, setFecha] = useState(hoy);
  const [cuantosDias, setCuantosDias] = useState(DIAS_A_LA_VISTA);
  const [personas, setPersonas] = useState(2);
  const [elegida, setElegida] = useState<{ ambiente: number; hora: string } | null>(null);
  const [datos, setDatos] = useState({ nombre: '', telefono: '', nota: '' });
  const horas = useLectura<Horas>(
    portal?.reservas
      ? `/enlaces/${codigo}/horarios?fecha=${fecha}&personas=${String(personas)}`
      : null,
  );
  const {
    enviar,
    enviando,
    problema: rechazo,
  } = useEnvio((respuesta) => {
    void ir(`/reserva/${respuesta.seguimiento}`);
  });
  if (portal === undefined) return <Espera problema={problema} volver={volver} />;
  if (!portal.reservas) return <NoEsta />;

  const dias = Array.from({ length: Math.min(cuantosDias, portal.reserva_dias + 1) }, (_, i) =>
    sumarDias(hoy, i),
  );
  const conHoras = horas.datos?.ambientes.filter((uno) => uno.horas.length > 0) ?? [];
  const poner = (campo: keyof typeof datos) => (valor: string) => {
    setDatos((antes) => ({ ...antes, [campo]: valor }));
  };
  return (
    <Marco lugar={portal} legales={portal.legales}>
      <main className="cuerpo formulario">
        <h2>Reserva tu mesa</h2>
        <form
          onSubmit={(evento) => {
            evento.preventDefault();
            if (elegida === null) return;
            enviar(`/enlaces/${codigo}/reservas`, {
              ambiente_id: elegida.ambiente,
              fecha,
              hora: elegida.hora,
              personas,
              nombre: datos.nombre.trim(),
              telefono: datos.telefono.replace(/[\s-]/g, ''),
              nota: datos.nota.trim() === '' ? null : datos.nota.trim(),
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
              alCambiar={(valor) => {
                setPersonas(valor);
                setElegida(null);
              }}
            />
          </div>
          <fieldset>
            <legend>Día</legend>
            <div className="dias">
              {dias.map((dia) => (
                <label key={dia} className={clases('dia', dia === fecha && 'elegida')}>
                  <input
                    type="radio"
                    name="dia"
                    checked={dia === fecha}
                    onChange={() => {
                      setFecha(dia);
                      setElegida(null);
                    }}
                  />
                  <small>{dia === hoy ? 'hoy' : corto.format(comoFecha(dia))}</small>
                  <span>{largo.format(comoFecha(dia))}</span>
                </label>
              ))}
              {cuantosDias <= portal.reserva_dias && (
                <button
                  type="button"
                  className="dia"
                  onClick={() => {
                    setCuantosDias((antes) => antes + DIAS_A_LA_VISTA);
                  }}
                >
                  Más días
                </button>
              )}
            </div>
          </fieldset>
          {horas.datos === undefined && horas.problema === undefined && (
            <p className="tenue">Buscando horas libres</p>
          )}
          <Aviso problema={horas.problema ?? null} />
          {horas.datos !== undefined && conHoras.length === 0 && (
            <p className="vacio">No quedan mesas ese día. Prueba con otro.</p>
          )}
          {conHoras.map((ambiente) => (
            <fieldset key={ambiente.ambiente_id}>
              <legend>{ambiente.nombre}</legend>
              <div className="horas">
                {ambiente.horas.map((hora) => {
                  const puesta =
                    elegida?.ambiente === ambiente.ambiente_id && elegida.hora === hora;
                  return (
                    <label key={hora} className={clases('hora', puesta && 'elegida')}>
                      <input
                        type="radio"
                        name="hora"
                        checked={puesta}
                        onChange={() => {
                          setElegida({ ambiente: ambiente.ambiente_id, hora });
                        }}
                      />
                      {hora}
                    </label>
                  );
                })}
              </div>
            </fieldset>
          ))}
          {elegida !== null && (
            <div className="aparece">
              <Campo
                nombre="Tu nombre"
                valor={datos.nombre}
                alCambiar={poner('nombre')}
                completar="name"
                error={rechazo?.campos['nombre']}
              />
              <Campo
                nombre="Teléfono"
                tipo="tel"
                maximo={16}
                valor={datos.telefono}
                alCambiar={poner('telefono')}
                completar="tel"
                error={rechazo?.campos['telefono']}
              />
              <Campo
                nombre="Nota"
                maximo={200}
                valor={datos.nota}
                alCambiar={poner('nota')}
                opcional
              />
              <button type="submit" className="accion" disabled={enviando}>
                {enviando ? 'Reservando' : `Reservar a las ${elegida.hora}`}
              </button>
            </div>
          )}
          <Aviso problema={rechazo} />
        </form>
      </main>
    </Marco>
  );
}

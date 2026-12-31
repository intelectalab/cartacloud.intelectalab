import { Ban, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { useConsulta, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { SegunConsulta } from '../componentes/Estados';
import { useFiltros } from '../estructura/filtros';
import { Campo } from '../formulario/Campo';
import { aEntero, deEntero, type DefinicionDeCampo } from '../formulario/campos';
import { listarTodo } from '../recursos/useTodo';
import { diasDelMes, HORAS_DEL_DIA, hoyEnLima, sumarDias } from '../util/fechas';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { ElegirLocal } from './ElegirLocal';
import { FormularioLateral } from './FormularioLateral';
import { horas, type CostoLaboral, type Integrante, type Turno } from './tipos';
import { comoOpciones, useEquipo } from './useEquipo';

const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

const VENTA: DefinicionDeCampo = {
  clave: 'venta',
  etiqueta: 'Venta esperada',
  tipo: 'decimal',
  decimales: 2,
  unidad: 'soles',
  obligatorio: true,
  ayuda: 'Empieza con la venta de la semana anterior. Cámbiala si esperas vender otra cosa.',
};

const HORARIO: readonly DefinicionDeCampo[] = [
  { clave: 'fecha', etiqueta: 'Día', tipo: 'fecha', obligatorio: true },
  {
    clave: 'inicio',
    etiqueta: 'Entra',
    tipo: 'lista',
    opciones: HORAS_DEL_DIA,
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'fin',
    etiqueta: 'Sale',
    tipo: 'lista',
    opciones: HORAS_DEL_DIA,
    obligatorio: true,
    mitad: true,
    ayuda: 'Si sale después de la medianoche, elige la hora del día siguiente.',
  },
  { clave: 'puesto', etiqueta: 'Puesto', tipo: 'texto', maximo: 80 },
];

interface Edicion {
  turno: Turno | null;
  usuario: string;
  fecha: string;
}

export function lunesDe(dia: string): string {
  const dias = diasDelMes(dia.slice(0, 7));
  return dias[Math.floor(dias.indexOf(dia) / 7) * 7] ?? dia;
}

function Semana({
  equipo,
  turnos,
  dias,
  alAbrir,
}: {
  equipo: readonly Integrante[];
  turnos: readonly Turno[];
  dias: readonly string[];
  alAbrir: (edicion: Edicion) => void;
}) {
  const activos = new Set(equipo.map(({ id }) => id));
  const ausentes = [...new Set(turnos.map(({ usuario_id }) => usuario_id))]
    .filter((id) => !activos.has(id))
    .map((id) => ({ id, nombre: 'Ya no trabaja aquí', costo_hora_cent: null }));
  return (
    <div className="semana" tabIndex={0} role="group" aria-label="Turnos de la semana">
      <table>
        <thead>
          <tr>
            <th scope="col">Persona</th>
            {dias.map((dia, i) => (
              <th key={dia} scope="col">
                {DIAS[i]}
                <small>{fechaCorta(dia).slice(0, 5)}</small>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {[...equipo, ...ausentes].map(({ id, nombre, costo_hora_cent }) => (
            <tr key={id}>
              <th scope="row">
                {nombre}
                <small>
                  {horas(
                    turnos
                      .filter(({ usuario_id }) => usuario_id === id)
                      .reduce((total, { segundos }) => total + segundos, 0),
                  )}
                </small>
              </th>
              {dias.map((dia, i) => (
                <td key={dia}>
                  {turnos
                    .filter(({ usuario_id, fecha }) => usuario_id === id && fecha === dia)
                    .map((turno) => (
                      <button
                        key={turno.id}
                        type="button"
                        className="turno"
                        aria-label={`${nombre}, ${DIAS[i] ?? ''} de ${turno.inicio} a ${turno.fin}`}
                        onClick={() => {
                          alAbrir({ turno, usuario: String(id), fecha: dia });
                        }}
                      >
                        {turno.inicio} a {turno.fin}
                      </button>
                    ))}
                  {activos.has(id) && (
                    <Boton
                      icono={Plus}
                      variante="tenue"
                      nombre={`Agregar turno a ${nombre} el ${(DIAS[i] ?? '').toLowerCase()}`}
                      motivo={
                        costo_hora_cent === null ? 'Primero escribe su costo en Equipo' : null
                      }
                      onClick={() => {
                        alAbrir({ turno: null, usuario: String(id), fecha: dia });
                      }}
                    />
                  )}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function CostoDeLaSemana({
  turnos,
  anterior,
}: {
  turnos: readonly Turno[];
  anterior: CostoLaboral;
}) {
  const vendida = anterior.venta_neta_cent;
  const [venta, setVenta] = useState(vendida > 0 ? deEntero(vendida, 2) : '');
  const costo = turnos.reduce((total, { costo_cent }) => total + costo_cent, 0);
  const segundos = turnos.reduce((total, turno) => total + turno.segundos, 0);
  const esperada = aEntero(venta, 2);
  const parte = esperada === null || esperada === 0 ? null : Math.round((costo * 10000) / esperada);
  const meta = anterior.meta_laboral_bp;
  return (
    <div className="semana-costo">
      <dl className="datos" aria-live="polite">
        <div>
          <dt>Horas programadas</dt>
          <dd>{horas(segundos)}</dd>
        </div>
        <div>
          <dt>Costo de la semana</dt>
          <dd>{soles(costo)}</dd>
        </div>
        <div>
          <dt>Sobre la venta esperada</dt>
          <dd>
            {parte === null ? 'Escribe la venta' : porcentaje(parte)}
            {parte !== null && meta !== null && (
              <span className={`insignia insignia-${parte > meta ? 'atencion' : 'bien'}`}>
                Meta {porcentaje(meta)}
              </span>
            )}
          </dd>
        </div>
      </dl>
      <Campo
        campo={VENTA}
        valor={venta}
        error={
          venta !== '' && esperada === null ? 'Escribe un número con hasta 2 decimales.' : undefined
        }
        alCambiar={(texto) => {
          setVenta(String(texto));
        }}
      />
    </div>
  );
}

function TurnosDelLocal({ local, alCambiar }: { local: string; alCambiar: () => void }) {
  const [lunes, setLunes] = useState(() => lunesDe(hoyEnLima()));
  const [version, setVersion] = useState(0);
  const [edicion, setEdicion] = useState<Edicion | null>(null);
  const [porAnular, setPorAnular] = useState<Turno | null>(null);
  const domingo = sumarDias(lunes, 6);
  const equipo = useEquipo(local);
  const turnos = usePeticion(
    'turnosDePersonal',
    JSON.stringify([local, lunes, version]),
    (cliente, senal) =>
      listarTodo<Turno>(
        cliente,
        RUTAS.turnosDePersonal.ruta,
        { local_id: local, desde: lunes, hasta: domingo },
        senal,
      ),
  );
  const anterior = useConsulta<CostoLaboral>('costoLaboral', {
    local_id: local,
    desde: sumarDias(lunes, -7),
    hasta: sumarDias(lunes, -1),
  });
  const terminar = () => {
    setEdicion(null);
    setPorAnular(null);
    setVersion((antes) => antes + 1);
    alCambiar();
  };
  const elegido = edicion?.turno ?? null;

  return (
    <>
      <div className="semana-barra">
        <Boton
          icono={ChevronLeft}
          nombre="Semana anterior"
          onClick={() => {
            setLunes(sumarDias(lunes, -7));
          }}
        />
        <strong>
          {fechaCorta(lunes)} al {fechaCorta(domingo)}
        </strong>
        <Boton
          icono={ChevronRight}
          nombre="Semana siguiente"
          onClick={() => {
            setLunes(sumarDias(lunes, 7));
          }}
        />
      </div>
      <SegunConsulta consulta={equipo} espera="Tus turnos aparecerán aquí">
        {(personas) => (
          <SegunConsulta consulta={turnos} espera="Tus turnos aparecerán aquí">
            {(programados) => (
              <>
                {anterior.tipo === 'lista' && (
                  <CostoDeLaSemana key={lunes} turnos={programados} anterior={anterior.datos} />
                )}
                <Semana
                  equipo={personas}
                  turnos={programados}
                  dias={Array.from({ length: 7 }, (_, i) => sumarDias(lunes, i))}
                  alAbrir={setEdicion}
                />
                {edicion && (
                  <FormularioLateral
                    titulo={elegido === null ? 'Nuevo turno' : 'Cambiar turno'}
                    campos={[
                      ...(elegido === null
                        ? [
                            {
                              clave: 'usuario_id',
                              etiqueta: 'Persona',
                              tipo: 'lista',
                              numerica: true,
                              obligatorio: true,
                              opciones: comoOpciones(personas),
                            } as const,
                          ]
                        : []),
                      ...HORARIO,
                    ]}
                    inicial={{
                      usuario_id: edicion.usuario,
                      fecha: edicion.fecha,
                      inicio: elegido?.inicio ?? '',
                      fin: elegido?.fin ?? '',
                      puesto:
                        elegido === null
                          ? (personas.find(({ id }) => String(id) === edicion.usuario)?.puesto ??
                            '')
                          : (elegido.puesto ?? ''),
                    }}
                    aviso="El turno quedó guardado."
                    envioDe={(valores) =>
                      elegido === null
                        ? {
                            metodo: 'crear',
                            ruta: RUTAS.turnosDePersonal.ruta,
                            cuerpo: { ...valores, local_id: Number(local) },
                          }
                        : {
                            metodo: 'modificar',
                            ruta: `${RUTAS.turnosDePersonal.ruta}/${String(elegido.id)}`,
                            cuerpo: valores,
                          }
                    }
                    alCerrar={() => {
                      setEdicion(null);
                    }}
                    alTerminar={terminar}
                  >
                    {elegido && (
                      <Boton
                        icono={Ban}
                        variante="tenue"
                        onClick={() => {
                          setPorAnular(elegido);
                          setEdicion(null);
                        }}
                      >
                        Anular turno
                      </Boton>
                    )}
                  </FormularioLateral>
                )}
              </>
            )}
          </SegunConsulta>
        )}
      </SegunConsulta>
      {porAnular && (
        <ConfirmarConMotivo
          titulo="Anular turno"
          aceptar="Anular turno"
          ruta={`${RUTAS.turnosDePersonal.ruta}/${String(porAnular.id)}/anulacion`}
          alCerrar={() => {
            setPorAnular(null);
          }}
          alTerminar={terminar}
        >
          Dejará de contar en las horas y el costo programados.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function Turnos({ alCambiar }: { alCambiar: () => void }) {
  const { local } = useFiltros();
  return local === null ? (
    <ElegirLocal para="ver sus turnos" />
  ) : (
    <TurnosDelLocal key={local} local={local} alCambiar={alCambiar} />
  );
}

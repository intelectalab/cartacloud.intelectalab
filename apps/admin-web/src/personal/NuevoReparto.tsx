import { Calculator, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Confirmacion, PanelLateral } from '../componentes/Dialogo';
import { Campo } from '../formulario/Campo';
import {
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
} from '../formulario/campos';
import { soles } from '../util/formato';
import { TablaDeReparto } from './TablaDeReparto';
import { REGLAS, REPARTOS, type Regla, type RepartoCalculado, type TipoDeReparto } from './tipos';

const BASE: readonly DefinicionDeCampo[] = [
  { clave: 'desde', etiqueta: 'Desde', tipo: 'fecha', obligatorio: true, mitad: true },
  { clave: 'hasta', etiqueta: 'Hasta', tipo: 'fecha', obligatorio: true, mitad: true },
  {
    clave: 'regla',
    etiqueta: 'Cómo se reparte',
    tipo: 'lista',
    obligatorio: true,
    opciones: Object.entries(REGLAS).map(([valor, nombre]) => ({ valor, nombre })),
  },
];

const PESO = 'peso:';

const pesoDe = (puesto: string): DefinicionDeCampo => ({
  clave: `${PESO}${puesto}`,
  etiqueta: `Peso de ${puesto === '' ? 'quien no tiene puesto' : puesto}`,
  tipo: 'decimal',
  decimales: 2,
  maximo: 1000000,
  unidad: '%',
  obligatorio: true,
  mitad: true,
  ayuda: 'Con 100 % cada hora cuenta igual. Con 150 % cuenta una vez y media.',
});

export function NuevoReparto({
  tipo,
  local,
  desde,
  hasta,
  alCerrar,
  alTerminar,
}: {
  tipo: TipoDeReparto;
  local: string;
  desde: string;
  hasta: string;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const avisar = useAvisar();
  const calculo = useEnvio();
  const cierre = useEnvio();
  const [borrador, setBorrador] = useState<Borrador>({ desde, hasta, regla: 'horas' });
  const [errores, setErrores] = useState<Errores>({});
  const [puestos, setPuestos] = useState<readonly string[]>([]);
  const [hecho, setHecho] = useState<{ pedido: object; reparto: RepartoCalculado } | null>(null);
  const [confirmando, setConfirmando] = useState(false);
  const regla = borrador['regla'] as Regla;
  const campos = [...BASE, ...(regla === 'horas_ponderadas' ? puestos.map(pesoDe) : [])];
  const ruta = RUTAS[tipo].ruta;
  const reparto = hecho?.reparto;

  const calcular = async () => {
    const { valores, errores: hallados } = desdeBorrador(campos, borrador);
    setErrores(hallados);
    if (Object.keys(hallados).length > 0) return;
    const pedido = {
      local_id: Number(local),
      desde: valores['desde'],
      hasta: valores['hasta'],
      regla,
      factores:
        regla === 'horas_ponderadas'
          ? puestos.map((puesto) => ({
              puesto: puesto === '' ? null : puesto,
              factor_bp: valores[`${PESO}${puesto}`],
            }))
          : [],
    };
    const envio = await calculo.enviar('crear', `${ruta}/calculo`, pedido);
    if (envio === null) return;
    const calculado = envio.respuesta as RepartoCalculado;
    const hallada = [...new Set(calculado.lineas.map(({ puesto }) => puesto ?? ''))];
    const todos = [...new Set([...puestos, ...hallada])].sort();
    setPuestos(todos);
    setBorrador((antes) => ({
      ...Object.fromEntries(todos.map((puesto) => [`${PESO}${puesto}`, '100'])),
      ...antes,
    }));
    setHecho({ pedido, reparto: calculado });
  };

  const cerrar = async () => {
    if (hecho === null) return;
    const cuerpo = { ...hecho.pedido, revision: hecho.reparto.revision };
    const cerrado = await cierre.enviar('crear', ruta, cuerpo);
    setConfirmando(false);
    if (cerrado === null) {
      setHecho(null);
      return;
    }
    avisar('bien', 'El reparto quedó cerrado.');
    alTerminar();
  };

  return (
    <>
      <PanelLateral
        titulo={`Repartir: ${REPARTOS[tipo].nombre.toLowerCase()}`}
        alCerrar={alCerrar}
        pie={
          <>
            <Boton onClick={alCerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={
                reparto === undefined
                  ? 'Primero calcula el reparto'
                  : reparto.impedimentos.length > 0
                    ? 'Resuelve lo que falta'
                    : null
              }
              onClick={() => {
                setConfirmando(true);
              }}
            >
              Cerrar reparto
            </Boton>
          </>
        }
      >
        <div className="campos">
          <AvisoDeProblema problema={cierre.problema ?? calculo.problema} />
          {campos.map((campo) => (
            <Campo
              key={campo.clave}
              campo={campo}
              valor={borrador[campo.clave] ?? ''}
              error={errores[campo.clave] ?? calculo.problema?.campos[campo.clave]}
              alCambiar={(nuevo) => {
                setBorrador((antes) => ({ ...antes, [campo.clave]: nuevo }));
                setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
                setHecho(null);
              }}
            />
          ))}
          <Boton
            icono={Calculator}
            motivo={calculo.enviando ? 'Calculando' : null}
            onClick={() => {
              void calcular();
            }}
          >
            Calcular
          </Boton>
          {reparto && (
            <div className="reparto" aria-live="polite">
              <p className="cifra-suelta">
                <strong>{soles(reparto.pozo_cent)}</strong> por repartir
              </p>
              {reparto.impedimentos.length > 0 && (
                <ul className="impedimentos">
                  {reparto.impedimentos.map(({ codigo, detalle }) => (
                    <li key={codigo}>
                      <TriangleAlert size={17} aria-hidden />
                      {detalle}
                    </li>
                  ))}
                </ul>
              )}
              {reparto.lineas.length > 0 && (
                <TablaDeReparto lineas={reparto.lineas} regla={regla} />
              )}
            </div>
          )}
        </div>
      </PanelLateral>
      {confirmando && reparto && (
        <Confirmacion
          titulo="Cerrar reparto"
          aceptar="Cerrar reparto"
          motivo={cierre.enviando ? 'Guardando' : null}
          alCancelar={() => {
            setConfirmando(false);
          }}
          alAceptar={() => {
            void cerrar();
          }}
        >
          <p>
            Repartirás {soles(reparto.pozo_cent)} entre {String(reparto.lineas.length)} personas.
            Después no se puede cambiar.
          </p>
        </Confirmacion>
      )}
    </>
  );
}

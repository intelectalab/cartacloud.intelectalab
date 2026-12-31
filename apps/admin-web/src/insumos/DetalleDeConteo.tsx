import { ClipboardCheck, Save, Search } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { aEntero, deEntero } from '../formulario/campos';
import { fechaCorta, soles } from '../util/formato';
import { contiene } from '../util/texto';
import { conSigno, conUnidad } from './cantidades';
import { useInsumos } from './consultas';
import { pasoDe } from './Conteos';
import type { DetalleDeUnConteo, LineaContada } from './tipos';

const escritoEn = (lineas: readonly LineaContada[]): Record<string, string> =>
  Object.fromEntries(
    lineas.map(({ insumo_id, contado_mil }) => [String(insumo_id), deEntero(contado_mil, 3)]),
  );

function Contar({ conteo, recargar }: { conteo: DetalleDeUnConteo; recargar: () => void }) {
  const { consulta, activos } = useInsumos();
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [guardado, setGuardado] = useState(() => escritoEn(conteo.lineas));
  const [escrito, setEscrito] = useState(guardado);
  const [buscar, setBuscar] = useState('');
  const [errores, setErrores] = useState<ReadonlySet<string>>(new Set());
  const [confirmar, setConfirmar] = useState(false);
  const contables = activos.filter(({ modo_descarga }) => modo_descarga !== 'ninguna');
  const ruta = `${RUTAS.conteos.ruta}/${String(conteo.id)}`;
  const llenos = Object.entries(escrito).filter(([, texto]) => texto.trim() !== '');
  const cambiados = llenos.filter(([id, texto]) => guardado[id] !== texto);
  const vaciados = Object.keys(guardado).filter((id) => (escrito[id] ?? '').trim() === '');

  const guardar = async (): Promise<boolean> => {
    const leidos = cambiados.map(([id, texto]) => ({ id, valor: aEntero(texto, 3) }));
    const malos = [
      ...leidos.filter(({ valor }) => valor === null).map(({ id }) => id),
      ...vaciados,
    ];
    setErrores(new Set(malos));
    if (malos.length > 0) {
      setBuscar('');
      return false;
    }
    if (leidos.length === 0) return true;
    const lineas = leidos.map(({ id, valor }) => ({ insumo_id: Number(id), contado_mil: valor }));
    if ((await enviar('crear', `${ruta}/anotaciones`, { lineas })) === null) return false;
    setGuardado(escrito);
    return true;
  };
  const terminar = async () => {
    setConfirmar(false);
    if ((await guardar()) && (await enviar('crear', `${ruta}/declaracion`, undefined))) recargar();
  };

  return (
    <SegunConsulta consulta={consulta} espera="Tus insumos aparecerán aquí">
      {() => (
        <Tarjeta
          titulo="Cuenta lo que hay"
          explica="El stock del sistema no se muestra hasta que termines, para que cuentes lo que ves. Lo que dejes vacío no cambia."
          accion={
            <>
              <Boton
                icono={Save}
                motivo={
                  enviando
                    ? 'Guardando'
                    : cambiados.length + vaciados.length === 0
                      ? 'No hay nada nuevo que guardar'
                      : null
                }
                onClick={() => {
                  void guardar().then((bien) => {
                    if (bien) avisar('bien', 'Se guardó tu avance.');
                  });
                }}
              >
                Guardar avance
              </Boton>
              <Boton
                variante="principal"
                motivo={
                  enviando ? 'Guardando' : llenos.length === 0 ? 'Cuenta al menos un insumo' : null
                }
                onClick={() => {
                  setConfirmar(true);
                }}
              >
                Terminar de contar
              </Boton>
            </>
          }
        >
          <AvisoDeProblema problema={problema} />
          {contables.length === 0 ? (
            <Vacio icono={ClipboardCheck} titulo="Todavía no tienes insumos que contar" />
          ) : (
            <>
              <label className="buscador">
                <Search size={16} aria-hidden />
                <input
                  type="text"
                  placeholder="Buscar"
                  aria-label="Buscar un insumo"
                  value={buscar}
                  onChange={(evento) => {
                    setBuscar(evento.target.value);
                  }}
                />
              </label>
              <ul className="renglones por-contar">
                {contables
                  .filter(({ nombre }) => contiene(nombre, buscar))
                  .map(({ id, nombre, unidad_consumo }) => {
                    const clave = String(id);
                    return (
                      <li key={clave}>
                        <label className="recortado" htmlFor={`contado-${clave}`}>
                          {nombre}
                          {errores.has(clave) && (
                            <small className="campo-error" role="alert">
                              Escribe un número con hasta 3 decimales. Si no queda nada, escribe 0.
                            </small>
                          )}
                        </label>
                        <div className="entrada">
                          <input
                            id={`contado-${clave}`}
                            type="text"
                            inputMode="decimal"
                            autoComplete="off"
                            aria-invalid={errores.has(clave) || undefined}
                            value={escrito[clave] ?? ''}
                            onChange={(evento) => {
                              const { value } = evento.target;
                              setEscrito((antes) => ({ ...antes, [clave]: value }));
                            }}
                          />
                          <span>{unidad_consumo}</span>
                        </div>
                      </li>
                    );
                  })}
              </ul>
            </>
          )}
          {confirmar && (
            <Confirmacion
              titulo="Terminar de contar"
              aceptar="Terminar"
              alCancelar={() => {
                setConfirmar(false);
              }}
              alAceptar={() => {
                void terminar();
              }}
            >
              <p>
                {`Contaste ${String(llenos.length)} de ${String(contables.length)} insumos. Después verás las diferencias y ya no podrás cambiar lo contado.`}
              </p>
            </Confirmacion>
          )}
        </Tarjeta>
      )}
    </SegunConsulta>
  );
}

function Revisar({ conteo, recargar }: { conteo: DetalleDeUnConteo; recargar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const [causas, setCausas] = useState<Record<string, string>>({});
  const distintos = conteo.lineas.filter(({ diferencia_mil }) => (diferencia_mil ?? 0) !== 0);
  const faltan = distintos.filter(({ insumo_id }) => !causas[String(insumo_id)]?.trim()).length;
  const cerrar = async () => {
    const hecho = await enviar('crear', `${RUTAS.conteos.ruta}/${String(conteo.id)}/cierre`, {
      causas: distintos.map(({ insumo_id }) => ({
        insumo_id,
        causa: causas[String(insumo_id)]?.trim(),
      })),
    });
    if (hecho) recargar();
  };
  return (
    <Tarjeta
      titulo="Revisa las diferencias"
      explica="Al cerrar, el stock queda igual a lo que contaste."
      accion={
        <Boton
          icono={ClipboardCheck}
          variante="principal"
          motivo={enviando ? 'Cerrando' : faltan > 0 ? 'Escribe la causa de cada diferencia' : null}
          onClick={() => {
            void cerrar();
          }}
        >
          Cerrar conteo
        </Boton>
      }
    >
      <AvisoDeProblema problema={problema} />
      {distintos.length === 0 ? (
        <Vacio icono={ClipboardCheck} titulo="Todo coincide con el sistema" />
      ) : (
        <ul className="renglones por-contar">
          {distintos.map((linea) => {
            const clave = String(linea.insumo_id);
            return (
              <li key={clave}>
                <label className="recortado" htmlFor={`causa-${clave}`}>
                  {linea.nombre}
                  <small>
                    {`${conSigno(linea.diferencia_mil ?? 0, linea.unidad_consumo)}${linea.valor_cent === null ? '' : `, ${soles(linea.valor_cent)}`}. Contaste ${conUnidad(linea.contado_mil, linea.unidad_consumo)}`}
                  </small>
                </label>
                <div className="entrada">
                  <input
                    id={`causa-${clave}`}
                    type="text"
                    autoComplete="off"
                    maxLength={200}
                    placeholder="Causa"
                    value={causas[clave] ?? ''}
                    onChange={(evento) => {
                      const { value } = evento.target;
                      setCausas((antes) => ({ ...antes, [clave]: value }));
                    }}
                  />
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </Tarjeta>
  );
}

function Cerrado({ conteo }: { conteo: DetalleDeUnConteo }) {
  const conValor = conteo.lineas.some(({ valor_cent }) => valor_cent !== null);
  return (
    <Tarjeta titulo="Lo que contaste">
      <TablaCompleta<LineaContada>
        nombre="insumos contados"
        consulta={{ tipo: 'lista', datos: conteo, recargar: () => undefined }}
        filasDe={conteo.lineas}
        vacia="Este conteo no tiene insumos"
        claveDe={({ insumo_id }) => String(insumo_id)}
        destinoDe={({ insumo_id }) => `/insumos/lista/${String(insumo_id)}`}
        columnas={[
          { id: 'insumo', titulo: 'Insumo', valor: ({ nombre }) => nombre },
          {
            id: 'contado',
            titulo: 'Contado',
            numerica: true,
            valor: ({ contado_mil }) => contado_mil,
            celda: ({ contado_mil, unidad_consumo }) => conUnidad(contado_mil, unidad_consumo),
          },
          {
            id: 'diferencia',
            titulo: 'Diferencia',
            numerica: true,
            valor: ({ diferencia_mil }) => diferencia_mil,
            celda: ({ diferencia_mil, unidad_consumo }) =>
              diferencia_mil === null ? null : conSigno(diferencia_mil, unidad_consumo),
          },
          ...(conValor
            ? [
                {
                  id: 'valor',
                  titulo: 'Valor',
                  numerica: true,
                  valor: ({ valor_cent }: LineaContada) => valor_cent,
                  celda: ({ valor_cent }: LineaContada) =>
                    valor_cent === null ? null : soles(valor_cent),
                },
              ]
            : []),
          { id: 'causa', titulo: 'Causa', valor: ({ causa }) => causa },
        ]}
      />
    </Tarjeta>
  );
}

export function DetalleDeConteo() {
  const { id = '' } = useParams();
  const consulta = useConsulta<DetalleDeUnConteo>('conteos', {}, id);
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(conteo) => (
        <>
          <Detalle
            titulo={`Conteo del ${fechaCorta(conteo.iniciado_en)}`}
            estado={pasoDe(conteo).toLowerCase()}
            datos={[
              { nombre: 'Lo empezó', valor: conteo.iniciado_por ?? 'Sin dato' },
              ...(conteo.cerrado_en === null
                ? []
                : [{ nombre: 'Cerró', valor: fechaCorta(conteo.cerrado_en) }]),
            ]}
          />
          {conteo.cerrado_en !== null ? (
            <Cerrado conteo={conteo} />
          ) : conteo.declarado_en !== null ? (
            <Revisar conteo={conteo} recargar={recargar} />
          ) : (
            <Contar key={conteo.id} conteo={conteo} recargar={recargar} />
          )}
        </>
      )}
    </SegunConsulta>
  );
}

import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { aEntero, deEntero } from '../formulario/campos';
import { conUnidad } from '../insumos/cantidades';
import { listarTodo } from '../recursos/useTodo';
import { PanelDeEnvio } from './PanelDeEnvio';
import type { LineaDePedido, Lote, PedidoCompleto } from './tipos';

interface Salida {
  clave: string;
  linea: LineaDePedido;
  cantidad: string;
  lote: string | null;
}

const salidaDe = (linea: LineaDePedido, cantidad: string): Salida => ({
  clave: crypto.randomUUID(),
  linea,
  cantidad,
  lote: null,
});

function fallaDe({ linea, cantidad, lote }: Salida, otras: readonly Salida[]): string | null {
  const valor = aEntero(cantidad, 3);
  if (cantidad.trim() === '' || valor === null) {
    return 'Escribe un número con hasta 3 decimales. Usa 0 si no sale.';
  }
  if (valor > 0 && linea.es_preparacion && lote === null) return 'Elige de qué lote sale.';
  const repetido = otras.some((una) => una.linea.id === linea.id && una.lote === lote);
  return lote !== null && repetido ? 'Ese lote ya está en la lista.' : null;
}

export function DespacharPedido({
  pedido,
  alCerrar,
  alTerminar,
}: {
  pedido: PedidoCompleto;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const parametros = { central_id: pedido.central_id, con_saldo: 'true' };
  const consulta = usePeticion('lotes', JSON.stringify(parametros), (cliente, senal) =>
    listarTodo<Lote>(cliente, RUTAS.lotes.ruta, parametros, senal),
  );
  const lotes = consulta.tipo === 'lista' ? consulta.datos : [];
  const [iniciales] = useState(() =>
    pedido.lineas.map((linea) => salidaDe(linea, deEntero(linea.pedido_mil, 3))),
  );
  const [salidas, setSalidas] = useState(iniciales);
  const [revisado, setRevisado] = useState(false);
  const fallas = new Map(
    salidas.map((salida) => [
      salida.clave,
      fallaDe(
        salida,
        salidas.filter(({ clave }) => clave !== salida.clave),
      ),
    ]),
  );
  const cambiar = (clave: string, datos: Partial<Salida>) => {
    setSalidas(salidas.map((una) => (una.clave === clave ? { ...una, ...datos } : una)));
  };
  const guardar = async () => {
    setRevisado(true);
    if ([...fallas.values()].some((falla) => falla !== null)) return;
    const hecho = await enviar(
      'crear',
      `${RUTAS.pedidosCentral.ruta}/${String(pedido.id)}/despacho`,
      {
        lineas: salidas.map(({ linea, cantidad, lote }) => ({
          linea_id: linea.id,
          despachado_mil: aEntero(cantidad, 3),
          lote_id: lote === null ? null : Number(lote),
        })),
      },
    );
    if (hecho === null) return;
    avisar('bien', 'El pedido salió y bajó del stock de la cocina central.');
    alTerminar();
  };
  return (
    <PanelDeEnvio
      titulo={`Despachar a ${pedido.local}`}
      guardar="Despachar"
      enviando={enviando}
      problema={problema}
      conCambios={salidas !== iniciales}
      alEnviar={() => {
        void guardar();
      }}
      alCerrar={alCerrar}
    >
      <div className="lineas-escritas">
        {salidas.map((salida, i) => {
          const { clave, linea, cantidad, lote } = salida;
          const primera = salidas.findIndex((una) => una.linea.id === linea.id) === i;
          const propios = lotes.filter(({ insumo_id }) => insumo_id === linea.insumo_id);
          const falla = revisado ? fallas.get(clave) : null;
          return (
            <fieldset key={clave} className="linea-escrita" aria-label={linea.insumo}>
              <div className="linea-de-producto">
                <strong>{linea.insumo}</strong>
                <span>{`Pidió ${conUnidad(linea.pedido_mil, linea.unidad_consumo)}`}</span>
                {!primera && (
                  <Boton
                    icono={X}
                    variante="tenue"
                    nombre={`Quitar este lote de ${linea.insumo}`}
                    onClick={() => {
                      setSalidas(salidas.filter((una) => una.clave !== clave));
                    }}
                  />
                )}
              </div>
              <div className="linea-datos">
                <label>
                  <span>Sale</span>
                  <div className="entrada">
                    <input
                      type="text"
                      inputMode="decimal"
                      autoComplete="off"
                      aria-label={`Cuánto sale de ${linea.insumo}`}
                      value={cantidad}
                      onChange={(evento) => {
                        cambiar(clave, { cantidad: evento.target.value });
                      }}
                    />
                    <span>{linea.unidad_consumo}</span>
                  </div>
                </label>
                {linea.es_preparacion && (
                  <div className="dato-de-linea">
                    <span>Lote</span>
                    <ListaDesplegable
                      nombre={`Lote de ${linea.insumo}`}
                      valor={lote}
                      sinElegir="Elige un lote"
                      sinOpciones={
                        consulta.tipo === 'cargando' ? 'Cargando' : 'No queda ningún lote'
                      }
                      opciones={propios.map((uno) => ({
                        valor: String(uno.id),
                        nombre: uno.codigo,
                        detalle: `Queda ${conUnidad(uno.queda_mil, uno.unidad_consumo)}`,
                      }))}
                      alElegir={(valor) => {
                        cambiar(clave, { lote: valor });
                      }}
                    />
                  </div>
                )}
              </div>
              {falla && (
                <p className="campo-error" role="alert">
                  {falla}
                </p>
              )}
              {linea.es_preparacion && primera && propios.length > 1 && (
                <div>
                  <Boton
                    icono={Plus}
                    variante="tenue"
                    onClick={() => {
                      const ultimo = salidas.findLastIndex((una) => una.linea.id === linea.id);
                      setSalidas(salidas.toSpliced(ultimo + 1, 0, salidaDe(linea, '')));
                    }}
                  >
                    Completar con otro lote
                  </Boton>
                </div>
              )}
            </fieldset>
          );
        })}
      </div>
    </PanelDeEnvio>
  );
}

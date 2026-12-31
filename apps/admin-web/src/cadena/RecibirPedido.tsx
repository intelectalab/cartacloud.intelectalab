import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Campo } from '../formulario/Campo';
import { aEntero, deEntero } from '../formulario/campos';
import { conUnidad } from '../insumos/cantidades';
import { PanelDeEnvio } from './PanelDeEnvio';
import type { PedidoCompleto } from './tipos';

export function RecibirPedido({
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
  const [iniciales] = useState<Readonly<Record<number, string>>>(() =>
    Object.fromEntries(
      pedido.lineas.map(({ id, despachado_mil }) => [id, deEntero(despachado_mil ?? 0, 3)]),
    ),
  );
  const [recibido, setRecibido] = useState(iniciales);
  const [nota, setNota] = useState('');
  const [revisado, setRevisado] = useState(false);
  const leidas = pedido.lineas.map((linea) => ({
    linea,
    valor: aEntero(recibido[linea.id] ?? '', 3),
  }));
  const difiere = leidas.some(
    ({ linea, valor }) => valor !== null && valor !== (linea.despachado_mil ?? 0),
  );
  const guardar = async () => {
    setRevisado(true);
    if (leidas.some(({ valor }) => valor === null) || (difiere && nota.trim() === '')) return;
    const hecho = await enviar(
      'crear',
      `${RUTAS.pedidosCentral.ruta}/${String(pedido.id)}/recepcion`,
      {
        nota: nota.trim() === '' ? null : nota.trim(),
        lineas: leidas.map(({ linea, valor }) => ({ linea_id: linea.id, recibido_mil: valor })),
      },
    );
    if (hecho === null) return;
    avisar('bien', difiere ? 'El pedido se recibió con diferencias.' : 'El pedido se recibió.');
    alTerminar();
  };
  return (
    <PanelDeEnvio
      titulo="Recibir el pedido"
      guardar="Recibir"
      enviando={enviando}
      problema={problema}
      conCambios={recibido !== iniciales || nota !== ''}
      alEnviar={() => {
        void guardar();
      }}
      alCerrar={alCerrar}
    >
      <p>Revisa lo que llegó. Si algo no coincide, corrige la cantidad.</p>
      <div className="lineas-escritas">
        {leidas.map(({ linea, valor }) => (
          <fieldset key={linea.id} className="linea-escrita" aria-label={linea.insumo}>
            <div className="linea-de-producto">
              <strong>{linea.insumo}</strong>
              <span>
                {[
                  `Salió ${conUnidad(linea.despachado_mil ?? 0, linea.unidad_consumo)}`,
                  ...(linea.lote === null ? [] : [`lote ${linea.lote}`]),
                ].join(', ')}
              </span>
            </div>
            <div className="linea-datos">
              <label>
                <span>Llegó</span>
                <div className="entrada">
                  <input
                    type="text"
                    inputMode="decimal"
                    autoComplete="off"
                    aria-label={`Cuánto llegó de ${linea.insumo}${linea.lote === null ? '' : `, lote ${linea.lote}`}`}
                    value={recibido[linea.id] ?? ''}
                    onChange={(evento) => {
                      setRecibido({ ...recibido, [linea.id]: evento.target.value });
                    }}
                  />
                  <span>{linea.unidad_consumo}</span>
                </div>
              </label>
            </div>
            {revisado && valor === null && (
              <p className="campo-error" role="alert">
                Escribe un número con hasta 3 decimales. Usa 0 si no llegó.
              </p>
            )}
          </fieldset>
        ))}
      </div>
      <Campo
        campo={{
          clave: 'nota',
          etiqueta: difiere ? 'Qué pasó con la diferencia' : 'Nota',
          tipo: 'parrafo',
          maximo: 500,
          obligatorio: difiere,
        }}
        valor={nota}
        error={
          revisado && difiere && nota.trim() === ''
            ? 'Explica la diferencia.'
            : problema?.campos['nota']
        }
        alCambiar={(texto) => {
          setNota(String(texto));
        }}
      />
    </PanelDeEnvio>
  );
}

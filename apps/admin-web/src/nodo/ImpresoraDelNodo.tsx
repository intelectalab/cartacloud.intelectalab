import { Printer } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import { useApi, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { ESTADOS_DE_IMPRESORA, resultadoDe, type EstadoDeImpresora, type Prueba } from './tipos';

const CADA_MS = 3_000;

export function ImpresoraDelNodo({
  impresora: { id, nombre, estado },
  encendido,
  puedeProbar,
}: {
  impresora: { id: number; nombre: string; estado: EstadoDeImpresora };
  encendido: boolean;
  puedeProbar: boolean;
}) {
  const { cliente } = useApi();
  const { enviar, enviando, problema } = useEnvio();
  const [prueba, setPrueba] = useState<Prueba | null>(null);
  const ruta = `${RUTAS.impresoras.ruta}/${String(id)}/prueba`;
  const esperando = prueba?.estado === 'pendiente';

  const mirar = useEffectEvent(async (senal: AbortSignal) => {
    const leida = await cliente
      .leer<{ prueba: Prueba | null }>(ruta, {}, senal)
      .catch(() => ({ prueba: null }));
    if (!senal.aborted && leida.prueba !== null) setPrueba(leida.prueba);
  });
  useEffect(() => {
    if (!esperando) return;
    const control = new AbortController();
    const reloj = setInterval(() => {
      void mirar(control.signal);
    }, CADA_MS);
    return () => {
      clearInterval(reloj);
      control.abort();
    };
  }, [esperando]);

  const probar = async () => {
    setPrueba(null);
    const hecho = await enviar('crear', ruta, undefined);
    if (hecho !== null) setPrueba(hecho.respuesta as Prueba);
  };
  const resultado = problema?.detalle ?? (prueba === null ? null : resultadoDe(prueba));
  return (
    <li>
      <span className="renglon-icono">
        <Printer size={19} aria-hidden />
      </span>
      <span>
        {nombre}
        <small role="status">
          {resultado ?? (encendido ? ESTADOS_DE_IMPRESORA[estado] : 'Sin comprobar')}
        </small>
      </span>
      {puedeProbar && (
        <span className="renglon-valor">
          <Boton
            nombre={`Probar ${nombre}`}
            motivo={
              encendido
                ? enviando || esperando
                  ? 'Enviando la prueba'
                  : null
                : 'El programa del local está apagado'
            }
            onClick={() => {
              void probar();
            }}
          >
            Probar
          </Boton>
        </span>
      )}
    </li>
  );
}

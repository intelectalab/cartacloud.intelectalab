import type { Registro } from '@panel/formulario/campos';
import { esMensajeDeVista, VISTA_PREVIA, type MensajeDeVista } from '@sitio/vista';
import { Monitor, Smartphone } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { SITIO, type Resumen } from './documento';

const ANCHOS = { computadora: 1280, celular: 390 } as const;
const ESPERA_AL_ESCRIBIR = 250;

export function VistaPrevia({
  documento,
  titulo,
  contenido,
}: {
  documento: Resumen['tipo'];
  titulo: string;
  contenido: Registro;
}) {
  const marco = useRef<HTMLIFrameElement>(null);
  const caja = useRef<HTMLDivElement>(null);
  const [aparato, setAparato] = useState<keyof typeof ANCHOS>('computadora');
  const [lista, setLista] = useState(false);
  const [espacio, setEspacio] = useState({ ancho: 0, alto: 0 });

  useEffect(() => {
    const alRecibir = ({ origin, data, source }: MessageEvent<unknown>) => {
      const esDelMarco = source === marco.current?.contentWindow;
      if (origin === SITIO && esDelMarco && !esMensajeDeVista(data)) setLista(true);
    };
    window.addEventListener('message', alRecibir);
    return () => {
      window.removeEventListener('message', alRecibir);
    };
  }, []);

  useEffect(() => {
    if (!lista) return;
    const mensaje: MensajeDeVista = { tipo: 'cartacloud.vista', documento, titulo, contenido };
    const espera = setTimeout(() => {
      marco.current?.contentWindow?.postMessage(mensaje, SITIO);
    }, ESPERA_AL_ESCRIBIR);
    return () => {
      clearTimeout(espera);
    };
  }, [lista, documento, titulo, contenido]);

  useLayoutEffect(() => {
    if (caja.current === null) return;
    const observador = new ResizeObserver(([medida]) => {
      if (medida === undefined) return;
      setEspacio({ ancho: medida.contentRect.width, alto: medida.contentRect.height });
    });
    observador.observe(caja.current);
    return () => {
      observador.disconnect();
    };
  }, []);

  const ancho = ANCHOS[aparato];
  const escala = espacio.ancho === 0 ? 1 : Math.min(1, espacio.ancho / ancho);
  return (
    <section className="tarjeta vista-previa" aria-label="Vista previa">
      <div className="vista-cabeza">
        <h2>Vista previa</h2>
        <div className="periodo" role="group" aria-label="Tamaño de la vista previa">
          {(
            [
              ['computadora', Monitor, 'Ver como en computadora'],
              ['celular', Smartphone, 'Ver como en celular'],
            ] as const
          ).map(([valor, Icono, nombre]) => (
            <button
              key={valor}
              type="button"
              aria-label={nombre}
              aria-pressed={aparato === valor}
              onClick={() => {
                setAparato(valor);
              }}
            >
              <Icono size={16} aria-hidden />
            </button>
          ))}
        </div>
      </div>
      <div ref={caja} className="vista-caja">
        <iframe
          ref={marco}
          title="Vista previa del sitio"
          src={`${SITIO}${VISTA_PREVIA}`}
          style={{
            width: ancho,
            height: espacio.alto / escala,
            transform: `scale(${String(escala)})`,
            marginInline: aparato === 'celular' && escala === 1 ? 'auto' : undefined,
          }}
        />
      </div>
    </section>
  );
}

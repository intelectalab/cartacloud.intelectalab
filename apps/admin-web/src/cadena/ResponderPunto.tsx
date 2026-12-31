import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { Campo } from '../formulario/Campo';
import { CampoDeFoto } from './CampoDeFoto';
import { PanelDeEnvio } from './PanelDeEnvio';
import type { PuntoRespondido } from './tipos';

const COMENTARIO = {
  clave: 'comentario',
  etiqueta: 'Comentario',
  tipo: 'parrafo',
  maximo: 500,
} as const;

export function ResponderPunto({
  punto,
  cumple: inicial,
  ruta,
  alCerrar,
  alTerminar,
}: {
  punto: PuntoRespondido;
  cumple: boolean;
  ruta: string;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const [cumple, setCumple] = useState(inicial);
  const [comentario, setComentario] = useState(punto.respuesta?.comentario ?? '');
  const [foto, setFoto] = useState('');
  const guardada = punto.respuesta?.con_foto === true;
  const falta = punto.exige_foto && cumple && foto === '' && !guardada;
  const guardar = async () => {
    const hecho = await enviar('crear', ruta, {
      item_id: punto.id,
      cumple,
      comentario: comentario.trim() === '' ? null : comentario.trim(),
      ...(foto === '' ? {} : { foto }),
    });
    if (hecho !== null) alTerminar();
  };
  return (
    <PanelDeEnvio
      titulo="Responder"
      enviando={enviando}
      problema={problema}
      motivo={falta ? 'Este punto necesita una foto' : null}
      conCambios={foto !== '' || comentario !== (punto.respuesta?.comentario ?? '')}
      alEnviar={() => {
        void guardar();
      }}
      alCerrar={alCerrar}
    >
      <p>{punto.texto}</p>
      <div className="segmentos segmentos-de-cadena" role="group" aria-label="Respuesta">
        {[true, false].map((valor) => (
          <button
            key={String(valor)}
            type="button"
            aria-pressed={cumple === valor}
            onClick={() => {
              setCumple(valor);
            }}
          >
            {valor ? 'Cumple' : 'No cumple'}
          </button>
        ))}
      </div>
      <CampoDeFoto
        valor={foto}
        guardada={guardada}
        obligatoria={punto.exige_foto && cumple}
        error={problema?.campos['foto']}
        alCambiar={setFoto}
      />
      <Campo
        campo={COMENTARIO}
        valor={comentario}
        error={problema?.campos['comentario']}
        alCambiar={(texto) => {
          setComentario(String(texto));
        }}
      />
    </PanelDeEnvio>
  );
}

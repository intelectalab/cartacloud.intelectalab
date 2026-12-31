import { Camera } from 'lucide-react';
import { useId, useState } from 'react';
import { prepararFoto } from './foto';

export function CampoDeFoto({
  valor,
  guardada,
  obligatoria,
  error,
  alCambiar,
}: {
  valor: string;
  guardada: boolean;
  obligatoria: boolean;
  error?: string | undefined;
  alCambiar: (foto: string) => void;
}) {
  const id = useId();
  const [propio, setPropio] = useState<string | null>(null);
  const [preparando, setPreparando] = useState(false);
  const elegir = async (archivo: File | undefined) => {
    if (archivo === undefined) return;
    setPreparando(true);
    const foto = await prepararFoto(archivo);
    setPreparando(false);
    setPropio(foto === null ? 'No pudimos leer esa foto. Toma otra o elige una imagen.' : null);
    if (foto !== null) alCambiar(foto);
  };
  const falla = propio ?? error;
  return (
    <div className="campo">
      <div className="campo-nombre">
        <label htmlFor={id}>Foto</label>
        {!obligatoria && <small>Opcional</small>}
      </div>
      <div className="foto-de-lista">
        {valor !== '' && <img src={valor} alt="Foto elegida" />}
        <label className="boton boton-secundario" htmlFor={id}>
          <Camera size={17} aria-hidden />
          {preparando
            ? 'Preparando'
            : valor !== '' || guardada
              ? 'Cambiar foto'
              : 'Tomar o elegir foto'}
        </label>
        {valor === '' && guardada && <span>Ya tiene una foto guardada.</span>}
        <input
          id={id}
          type="file"
          className="solo-lector"
          accept="image/*"
          aria-invalid={falla !== undefined || undefined}
          onChange={(evento) => {
            const archivo = evento.target.files?.[0];
            evento.target.value = '';
            void elegir(archivo);
          }}
        />
      </div>
      {falla !== undefined && (
        <p className="campo-error" role="alert">
          {falla}
        </p>
      )}
    </div>
  );
}

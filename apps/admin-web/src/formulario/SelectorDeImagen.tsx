import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';

const TIPOS = ['image/png', 'image/webp'];
const JPG = 'image/jpeg';
const PESO_MAXIMO = 300 * 1024;

export function SelectorDeImagen({
  id,
  nombre,
  icono: Icono,
  valor,
  conJpg = false,
  alCambiar,
}: {
  id: string;
  nombre: string;
  icono: LucideIcon;
  valor: string;
  conJpg?: boolean;
  alCambiar: (imagen: string) => void;
}) {
  const [error, setError] = useState<string | null>(null);
  const tipos = conJpg ? [...TIPOS, JPG] : TIPOS;
  const leer = (archivo: File | undefined) => {
    if (archivo === undefined) return;
    if (!tipos.includes(archivo.type) || archivo.size > PESO_MAXIMO) {
      setError(`Usa una imagen PNG${conJpg ? ', JPG' : ''} o WebP de hasta 300 KB.`);
      return;
    }
    setError(null);
    const lector = new FileReader();
    lector.onload = () => {
      if (typeof lector.result === 'string') alCambiar(lector.result);
    };
    lector.readAsDataURL(archivo);
  };
  return (
    <>
      <div className={`imagen ${/oscuro/i.test(nombre) ? 'imagen-oscura' : ''}`}>
        {valor !== '' && <img src={valor} alt={`${nombre} actual`} />}
        <label className="boton boton-secundario" htmlFor={id}>
          <Icono size={17} aria-hidden />
          {valor === '' ? 'Subir' : 'Cambiar'}
        </label>
        <input
          id={id}
          type="file"
          className="solo-lector"
          accept={tipos.join(',')}
          onChange={(evento) => {
            leer(evento.target.files?.[0]);
            evento.target.value = '';
          }}
        />
      </div>
      {error !== null && (
        <p className="campo-error" role="alert">
          {error}
        </p>
      )}
    </>
  );
}

import { Eye, EyeOff, type LucideIcon } from 'lucide-react';
import { useId, useState } from 'react';
import { Boton } from '../componentes/Boton';

export function CampoDeAcceso({
  nombre,
  icono: Icono,
  valor,
  alCambiar,
  tipo = 'text',
  completar,
  error,
  enfocar,
}: {
  nombre: string;
  icono: LucideIcon;
  valor: string;
  alCambiar: (valor: string) => void;
  tipo?: 'text' | 'email' | 'password' | 'codigo';
  completar: string;
  error?: string | undefined;
  enfocar?: boolean;
}) {
  const id = useId();
  const [visible, setVisible] = useState(false);
  const secreta = tipo === 'password';
  return (
    <div className="campo">
      <div className="campo-nombre">
        <label htmlFor={id}>{nombre}</label>
      </div>
      <div className="entrada entrada-con-icono">
        <Icono size={18} aria-hidden />
        <input
          id={id}
          ref={(elemento) => {
            if (enfocar) elemento?.focus();
          }}
          className={tipo === 'codigo' ? 'codigo' : undefined}
          type={secreta && !visible ? 'password' : tipo === 'email' ? 'email' : 'text'}
          inputMode={tipo === 'codigo' ? 'numeric' : undefined}
          autoComplete={completar}
          autoCapitalize="none"
          spellCheck={false}
          maxLength={tipo === 'codigo' ? 6 : 254}
          value={valor}
          aria-invalid={error !== undefined || undefined}
          aria-describedby={error === undefined ? undefined : `${id}-error`}
          onChange={(evento) => {
            const { value } = evento.target;
            alCambiar(tipo === 'codigo' ? value.replace(/\D/g, '') : value);
          }}
        />
        {secreta && (
          <Boton
            icono={visible ? EyeOff : Eye}
            nombre={visible ? 'Ocultar contraseña' : 'Ver contraseña'}
            variante="tenue"
            onClick={() => {
              setVisible(!visible);
            }}
          />
        )}
      </div>
      {error !== undefined && (
        <p id={`${id}-error`} className="campo-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}

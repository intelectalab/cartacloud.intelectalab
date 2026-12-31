import { useState, type ReactNode } from 'react';
import { useEnvio } from '../api/contexto';
import { Campo } from '../formulario/Campo';
import { AvisoDeProblema } from './AvisoDeProblema';
import { Confirmacion } from './Dialogo';

const MOTIVO = {
  clave: 'motivo',
  etiqueta: 'Motivo',
  tipo: 'texto',
  obligatorio: true,
  maximo: 200,
} as const;

export function ConfirmarConMotivo({
  titulo,
  aceptar,
  ruta,
  datos = {},
  minimo = 1,
  children,
  alCerrar,
  alTerminar,
}: {
  titulo: string;
  aceptar: string;
  ruta: string;
  datos?: Record<string, unknown>;
  minimo?: number;
  children: ReactNode;
  alCerrar: () => void;
  alTerminar: (respuesta: unknown) => void;
}) {
  const [motivo, setMotivo] = useState('');
  const { enviar, enviando, problema } = useEnvio();
  const falta =
    motivo.trim() === ''
      ? 'Escribe el motivo'
      : motivo.trim().length < minimo
        ? `Explica el motivo con al menos ${String(minimo)} letras`
        : null;
  const confirmar = async () => {
    const hecho = await enviar('crear', ruta, { ...datos, motivo: motivo.trim() });
    if (hecho) alTerminar(hecho.respuesta);
  };
  return (
    <Confirmacion
      titulo={titulo}
      aceptar={aceptar}
      peligro
      motivo={enviando ? 'Guardando' : falta}
      alCancelar={alCerrar}
      alAceptar={() => {
        void confirmar();
      }}
    >
      <p>{children}</p>
      <AvisoDeProblema problema={problema} />
      <Campo
        campo={MOTIVO}
        valor={motivo}
        error={problema?.campos['motivo']}
        alCambiar={(texto) => {
          setMotivo(String(texto));
        }}
      />
    </Confirmacion>
  );
}

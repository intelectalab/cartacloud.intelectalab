import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';

export interface Paso {
  texto: string;
  icono: LucideIcon;
  hecho: string;
  pregunta?: string;
  efecto?: string;
}

export function PasosDeEstado<E extends string>({
  ruta,
  siguientes,
  pasos,
  campo = 'estado',
  recargar,
}: {
  ruta: string;
  siguientes: readonly E[];
  pasos: Partial<Record<E, Paso>>;
  campo?: 'estado' | 'resultado';
  recargar: () => void;
}) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [conMotivo, setConMotivo] = useState<E | null>(null);
  const terminar = (hecho: string) => {
    setConMotivo(null);
    avisar('bien', hecho);
    recargar();
  };
  const pasar = async (nuevo: E, { hecho }: Paso) => {
    const enviado = await enviar('crear', ruta, { [campo]: nuevo }, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (enviado !== null) terminar(hecho);
  };
  const elegido = conMotivo === null ? undefined : pasos[conMotivo];
  return (
    <>
      {siguientes.map((nuevo, i) => {
        const paso = pasos[nuevo];
        if (paso === undefined) return null;
        return (
          <Boton
            key={nuevo}
            icono={paso.icono}
            variante={i === 0 ? 'principal' : 'secundario'}
            motivo={enviando ? 'Guardando' : null}
            onClick={() => {
              if (paso.pregunta === undefined) void pasar(nuevo, paso);
              else setConMotivo(nuevo);
            }}
          >
            {paso.texto}
          </Boton>
        );
      })}
      {elegido?.pregunta !== undefined && (
        <ConfirmarConMotivo
          titulo={elegido.pregunta}
          aceptar={elegido.texto}
          ruta={ruta}
          datos={{ [campo]: conMotivo }}
          alCerrar={() => {
            setConMotivo(null);
          }}
          alTerminar={() => {
            terminar(elegido.hecho);
          }}
        >
          {elegido.efecto}
        </ConfirmarConMotivo>
      )}
    </>
  );
}

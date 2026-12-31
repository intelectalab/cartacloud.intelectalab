import { MarcoDeAcceso } from '@panel/acceso/MarcoDeAcceso';
import { useSalir } from '@panel/acceso/salir';
import {
  ActivarSegundoFactor,
  RUTA_DEL_SEGUNDO_FACTOR,
  type Preparado,
} from '@panel/acceso/SegundoFactor';
import { useEnvio } from '@panel/api/contexto';
import { AvisoDeProblema } from '@panel/componentes/AvisoDeProblema';
import { Boton } from '@panel/componentes/Boton';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

export function ActivarPaso({ alTerminar }: { alTerminar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const { salir } = useSalir();
  const [preparado, setPreparado] = useState<Preparado | null>(null);
  const preparar = async () => {
    const hecho = await enviar('crear', RUTA_DEL_SEGUNDO_FACTOR, undefined);
    if (hecho !== null) setPreparado(hecho.respuesta as Preparado);
  };
  return (
    <MarcoDeAcceso titulo="Protege tu cuenta">
      <div className="acceso-formulario">
        <p>
          Desde aquí se ven los datos de todos los restaurantes. Por eso cada ingreso pide un código
          de tu celular.
        </p>
        <AvisoDeProblema problema={problema} />
        <Boton
          icono={ShieldCheck}
          variante="principal"
          motivo={enviando ? 'Preparando tu código' : null}
          onClick={() => {
            void preparar();
          }}
        >
          Activar los dos pasos
        </Boton>
        <Boton
          variante="tenue"
          onClick={() => {
            void salir();
          }}
        >
          Usar otra cuenta
        </Boton>
      </div>
      {preparado !== null && (
        <ActivarSegundoFactor
          preparado={preparado}
          alCerrar={() => {
            setPreparado(null);
          }}
          alTerminar={alTerminar}
        />
      )}
    </MarcoDeAcceso>
  );
}

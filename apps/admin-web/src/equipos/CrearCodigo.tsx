import { Clock3, Link2Off, MonitorSmartphone } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { fechaCorta } from '../util/formato';
import type { CajaConEquipo } from './tipos';

export function CrearCodigo({ caja, alCerrar }: { caja: CajaConEquipo; alCerrar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const [creado, setCreado] = useState<{ codigo_enlace: string; vence_en: string } | null>(null);
  const crear = async () => {
    const hecho = await enviar(
      'crear',
      `${RUTAS.cajas.ruta}/${String(caja.caja_id)}/enlace`,
      undefined,
    );
    if (hecho !== null) setCreado(hecho.respuesta as { codigo_enlace: string; vence_en: string });
  };
  const efectos = [
    { icono: MonitorSmartphone, texto: 'Sirve para un solo equipo y una sola vez' },
    creado === null
      ? { icono: Link2Off, texto: 'Anula el código anterior' }
      : { icono: Clock3, texto: `Vence el ${fechaCorta(creado.vence_en)}` },
  ];
  return (
    <PanelLateral
      titulo={`Activar equipo en ${caja.caja}`}
      alCerrar={alCerrar}
      pie={
        creado === null ? (
          <>
            <Boton onClick={alCerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={enviando ? 'Creando el código' : null}
              onClick={() => {
                void crear();
              }}
            >
              Crear código
            </Boton>
          </>
        ) : (
          <Boton variante="principal" onClick={alCerrar}>
            Listo
          </Boton>
        )
      }
    >
      <div className="pasos-con-codigo">
        <AvisoDeProblema problema={problema} />
        {creado === null ? (
          <h3>Ten a la mano el equipo que usará esta caja</h3>
        ) : (
          <>
            <h3>Escríbelo en el equipo: no se vuelve a mostrar</h3>
            <ParaCopiar nombre="Código de activación" texto={creado.codigo_enlace} />
          </>
        )}
        <ul className="renglones">
          {efectos.map(({ icono: Icono, texto }) => (
            <li key={texto}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              {texto}
            </li>
          ))}
        </ul>
      </div>
    </PanelLateral>
  );
}

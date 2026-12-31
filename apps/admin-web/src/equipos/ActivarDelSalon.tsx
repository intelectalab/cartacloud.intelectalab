import { Clock3, TabletSmartphone } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { Campo } from '../formulario/Campo';
import { fechaCorta } from '../util/formato';
import { USOS_DEL_SALON } from './tipos';

const LOCAL = { clave: 'local_id', etiqueta: 'Local', tipo: 'local', ninguno: 'Elige' } as const;
const USO = {
  clave: 'modo',
  etiqueta: 'Lo usará',
  tipo: 'lista',
  obligatorio: true,
  opciones: USOS_DEL_SALON,
} as const;

export function ActivarDelSalon({
  local,
  alCerrar,
}: {
  local: string | null;
  alCerrar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const [localId, setLocalId] = useState(local ?? '');
  const [modo, setModo] = useState<string>(USOS_DEL_SALON[0].valor);
  const [creado, setCreado] = useState<{ codigo_enlace: string; vence_en: string } | null>(null);
  const crear = async () => {
    const hecho = await enviar('crear', `${RUTAS.equiposDelSalon.ruta}/enlace`, {
      local_id: Number(localId),
      modo,
    });
    if (hecho !== null) setCreado(hecho.respuesta as { codigo_enlace: string; vence_en: string });
  };
  return (
    <PanelLateral
      titulo="Activar equipo de mozo o cocina"
      alCerrar={alCerrar}
      pie={
        creado === null ? (
          <>
            <Boton onClick={alCerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={enviando ? 'Creando el código' : localId === '' ? 'Elige el local' : null}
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
          <>
            <Campo
              campo={LOCAL}
              valor={localId}
              error={problema?.campos['local_id']}
              alCambiar={(valor) => {
                setLocalId(String(valor));
              }}
            />
            <Campo
              campo={USO}
              valor={modo}
              error={problema?.campos['modo']}
              alCambiar={(valor) => {
                setModo(String(valor));
              }}
            />
          </>
        ) : (
          <>
            <h3>Escríbelo en el equipo: no se vuelve a mostrar</h3>
            <ParaCopiar nombre="Código de activación" texto={creado.codigo_enlace} />
          </>
        )}
        <ul className="renglones">
          <li>
            <span className="renglon-icono">
              {creado === null ? (
                <TabletSmartphone size={19} aria-hidden />
              ) : (
                <Clock3 size={19} aria-hidden />
              )}
            </span>
            {creado === null
              ? 'Sirve para un solo equipo y una sola vez'
              : `Vence el ${fechaCorta(creado.vence_en)}`}
          </li>
        </ul>
      </div>
    </PanelLateral>
  );
}

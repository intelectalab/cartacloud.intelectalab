import { comoProblema, useApi } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { guardarArchivo } from '@panel/componentes/Descargar';
import { hoyEnLima } from '@panel/util/fechas';
import { Download } from 'lucide-react';
import { useState } from 'react';

export function DescargarInteresados({ filtros }: { filtros: Record<string, string> }) {
  const { cliente } = useApi();
  const avisar = useAvisar();
  const [preparando, setPreparando] = useState(false);
  const descargar = async () => {
    setPreparando(true);
    try {
      guardarArchivo(
        await cliente.descargar(`${RUTAS.prospectos.ruta}/descarga`, filtros),
        `interesados-${hoyEnLima()}.csv`,
      );
      avisar('bien', 'Tu archivo se descargó.');
    } catch (motivo) {
      const { campos, detalle } = comoProblema(motivo);
      avisar('mal', Object.values(campos)[0] ?? detalle);
    } finally {
      setPreparando(false);
    }
  };
  return (
    <Boton
      icono={Download}
      motivo={preparando ? 'Preparando tu archivo' : null}
      onClick={() => {
        void descargar();
      }}
    >
      Descargar
    </Boton>
  );
}

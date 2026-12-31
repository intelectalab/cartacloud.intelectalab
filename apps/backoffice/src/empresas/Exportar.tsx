import { comoProblema, useApi } from '@panel/api/contexto';
import type { ProblemaDeApi } from '@panel/api/problema';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { AvisoDeProblema } from '@panel/componentes/AvisoDeProblema';
import { Boton } from '@panel/componentes/Boton';
import { guardarArchivo } from '@panel/componentes/Descargar';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { Campo } from '@panel/formulario/Campo';
import { hoyEnLima } from '@panel/util/fechas';
import { FileSpreadsheet, KeyRound, ScrollText } from 'lucide-react';
import { useState } from 'react';

const MOTIVO = {
  clave: 'motivo',
  etiqueta: 'Motivo',
  tipo: 'texto',
  obligatorio: true,
  maximo: 200,
} as const;

const NOTAS = [
  { icono: FileSpreadsheet, texto: 'Un archivo con una hoja CSV por cada tipo de dato' },
  { icono: KeyRound, texto: 'No lleva contraseñas, PIN ni claves' },
  { icono: ScrollText, texto: 'Queda registrado en el historial del restaurante' },
];

export function Exportar({ id, ruc, alCerrar }: { id: number; ruc: string; alCerrar: () => void }) {
  const { cliente } = useApi();
  const avisar = useAvisar();
  const [motivo, setMotivo] = useState('');
  const [preparando, setPreparando] = useState(false);
  const [problema, setProblema] = useState<ProblemaDeApi | null>(null);
  const falta = preparando
    ? 'Preparando el archivo'
    : motivo.trim() === ''
      ? 'Escribe el motivo'
      : null;

  const descargar = async () => {
    if (falta !== null) return;
    setPreparando(true);
    setProblema(null);
    try {
      const archivo = await cliente.descargar(`${RUTAS.empresas.ruta}/${String(id)}/exportacion`, {
        motivo: motivo.trim(),
      });
      guardarArchivo(archivo, `cartacloud-${ruc}-${hoyEnLima()}.zip`);
      avisar('bien', 'Los datos se descargaron');
      alCerrar();
    } catch (encontrado) {
      setProblema(comoProblema(encontrado));
      setPreparando(false);
    }
  };

  return (
    <PanelLateral
      titulo="Descargar todos sus datos"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={falta}
            onClick={() => {
              void descargar();
            }}
          >
            Descargar
          </Boton>
        </>
      }
    >
      <form
        className="campos"
        noValidate
        onSubmit={(evento) => {
          evento.preventDefault();
          void descargar();
        }}
      >
        <AvisoDeProblema problema={problema} />
        <Campo
          campo={MOTIVO}
          valor={motivo}
          error={problema?.campos['motivo']}
          alCambiar={(texto) => {
            setMotivo(String(texto));
          }}
        />
      </form>
      <ul className="renglones">
        {NOTAS.map(({ icono: Icono, texto }) => (
          <li key={texto}>
            <span className="renglon-icono">
              <Icono size={19} aria-hidden />
            </span>
            <span>{texto}</span>
          </li>
        ))}
      </ul>
    </PanelLateral>
  );
}

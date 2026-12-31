import { Boton } from '@panel/componentes/Boton';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { ParaCopiar } from '@panel/componentes/ParaCopiar';
import { Clock3, Link2Off, MailCheck, Send } from 'lucide-react';

export interface Enlace {
  direccion: string;
  vence_en_horas: number;
  por_correo: boolean;
}

export function EnlaceDeAcceso({
  de,
  enlace,
  alCerrar,
}: {
  de: string;
  enlace: Enlace;
  alCerrar: () => void;
}) {
  const notas = [
    enlace.por_correo
      ? { icono: MailCheck, texto: 'También se lo enviamos por correo' }
      : { icono: Send, texto: 'Cópialo ahora y envíaselo: no se vuelve a mostrar' },
    { icono: Clock3, texto: `Vence en ${String(enlace.vence_en_horas)} horas` },
    { icono: Link2Off, texto: 'Sirve una sola vez y anula el enlace anterior' },
  ];
  return (
    <PanelLateral
      titulo={`Acceso de ${de}`}
      alCerrar={alCerrar}
      pie={
        <Boton variante="principal" onClick={alCerrar}>
          Listo
        </Boton>
      }
    >
      <ParaCopiar nombre="Enlace para crear su contraseña" texto={enlace.direccion} />
      <ul className="renglones">
        {notas.map(({ icono: Icono, texto }) => (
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

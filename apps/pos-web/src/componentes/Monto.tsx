import { admiteTecla } from '../util/dinero';
import { Teclado } from './Teclado';

export function Monto({
  nombre,
  texto,
  alCambiar,
  alAceptar,
  unidad = 'S/',
}: {
  nombre: string;
  texto: string;
  alCambiar: (texto: string) => void;
  alAceptar?: () => void;
  unidad?: string;
}) {
  return (
    <div className="monto">
      <output className="monto-valor" aria-label={nombre}>
        <small>{unidad}</small>
        {texto === '' ? '0' : texto}
      </output>
      <Teclado
        conPunto
        alTeclear={(tecla) => {
          const siguiente = `${texto}${tecla}`;
          if (admiteTecla(siguiente)) alCambiar(siguiente);
        }}
        alBorrar={() => {
          alCambiar(texto.slice(0, -1));
        }}
        {...(alAceptar ? { alAceptar } : {})}
      />
    </div>
  );
}

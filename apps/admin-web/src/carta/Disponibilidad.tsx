import { Store } from 'lucide-react';
import { SegunConsulta } from '../componentes/Estados';
import { Interruptor } from '../componentes/Interruptor';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta } from '../util/formato';
import { clases } from '../util/clases';
import type { Plato } from './tipos';
import { useAgotados } from './useAgotados';

export function Disponibilidad({ plato }: { plato: Plato }) {
  const { consulta, enviando, locales, marcar, retirar } = useAgotados();
  const motivo = enviando ? 'Guardando' : null;
  return (
    <Tarjeta
      titulo="Se puede vender en"
      explica="Apágalo cuando se acabe. El plato sigue en la carta, marcado como agotado."
    >
      <SegunConsulta consulta={consulta} espera="Tus locales aparecerán aquí">
        {(agotados) => (
          <ul className="renglones">
            {locales.map(({ id, nombre }) => {
              const agotado = agotados.find(
                ({ local_id, producto_id }) =>
                  String(local_id) === id && producto_id === Number(plato.id),
              );
              return (
                <li key={id} className={clases(agotado && 'renglon-apagado')}>
                  <span className="renglon-icono">
                    <Store size={19} aria-hidden />
                  </span>
                  <span>
                    {nombre}
                    {agotado && <small>Agotado desde el {fechaCorta(agotado.desde)}</small>}
                  </span>
                  <Interruptor
                    nombre={`Se puede vender en ${nombre}`}
                    encendido={agotado === undefined}
                    motivo={motivo ?? (plato.activo ? null : 'Primero reactiva el plato')}
                    alCambiar={() => {
                      void (agotado === undefined
                        ? marcar(Number(id), Number(plato.id), plato.nombre)
                        : retirar(agotado.id, plato.nombre));
                    }}
                  />
                </li>
              );
            })}
          </ul>
        )}
      </SegunConsulta>
    </Tarjeta>
  );
}

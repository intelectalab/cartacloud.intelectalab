import { Printer } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Boton } from '../componentes/Boton';
import { ErrorDelPos } from '../datos/error-del-pos';
import { useHacer, useNodo, usePersona } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import type { CobroHecho } from '../operaciones/cobro';
import { imprimirComprobantes } from '../operaciones/impresion';
import { soles } from '../util/dinero';
import { FORMAS, nombreDelComprobante, numeroDelComprobante } from './formas';

export function Cobrado({ cobro, alTerminar }: { cobro: CobroHecho; alTerminar: () => void }) {
  const { comprobantes, vueltoCent, cuenta } = cobro;
  const persona = usePersona();
  const { conexion } = useNodo();
  const { hacer, ocupado } = useHacer();
  const imprimir = (otraVez: boolean) => {
    void hacer((puesto) =>
      imprimirComprobantes(puesto, persona.id, {
        cuenta,
        comprobantes,
        formas: (forma) => FORMAS[forma].nombre,
        otraVez,
      }),
    );
  };
  const yaImpreso = useRef(false);
  useEffect(() => {
    if (yaImpreso.current || conexion !== 'conectado' || comprobantes.length === 0) return;
    yaImpreso.current = true;
    imprimir(false);
  });
  return (
    <section className="cobrado">
      <svg viewBox="0 0 80 80" aria-hidden>
        <circle cx="40" cy="40" r="36" pathLength={1} />
        <path d="M25 41l10.5 10.5 20-22" pathLength={1} />
      </svg>
      <h1>
        {comprobantes.length === 0
          ? 'Cuenta cerrada'
          : vueltoCent > 0
            ? 'Entrega el vuelto'
            : 'Venta cobrada'}
      </h1>
      <strong className="cobrado-monto">
        {soles(vueltoCent > 0 ? vueltoCent : (cuenta.totalCent ?? 0))}
      </strong>
      <ul>
        {comprobantes.map(({ id, tipo, serie, correlativo, importeTotalCent }) => (
          <li key={id}>
            {nombreDelComprobante(tipo)} {numeroDelComprobante(serie, correlativo)}
            <em>{soles(importeTotalCent)}</em>
          </li>
        ))}
      </ul>
      <div className="fila">
        <Boton
          icono={Printer}
          grande
          motivo={
            comprobantes.length === 0
              ? 'Esta cuenta no lleva comprobante'
              : conexion !== 'conectado'
                ? mensajeDe(new ErrorDelPos(conexion === 'sin_nodo' ? 'sin_nodo' : 'nodo_caido'))
                : ocupado
                  ? 'Imprimiendo'
                  : null
          }
          onClick={() => {
            imprimir(true);
          }}
        >
          Imprimir otra vez
        </Boton>
        <Boton variante="principal" grande onClick={alTerminar}>
          Siguiente venta
        </Boton>
      </div>
    </section>
  );
}

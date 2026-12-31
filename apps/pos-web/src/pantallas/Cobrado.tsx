import { Printer } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import type { CobroHecho } from '../operaciones/cobro';
import { soles } from '../util/dinero';
import { nombreDelComprobante, numeroDelComprobante } from './formas';

export function Cobrado({ cobro, alTerminar }: { cobro: CobroHecho; alTerminar: () => void }) {
  const { comprobantes, vueltoCent, cuenta } = cobro;
  return (
    <section className="cobrado">
      <svg viewBox="0 0 80 80" aria-hidden>
        <circle cx="40" cy="40" r="36" pathLength={1} />
        <path d="M25 41l10.5 10.5 20-22" pathLength={1} />
      </svg>
      <h1>{vueltoCent > 0 ? 'Entrega el vuelto' : 'Venta cobrada'}</h1>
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
          motivo="Todavía no se puede imprimir desde este equipo. El comprobante queda guardado con su número."
        >
          Imprimir
        </Boton>
        <Boton variante="principal" grande onClick={alTerminar}>
          Siguiente venta
        </Boton>
      </div>
    </section>
  );
}

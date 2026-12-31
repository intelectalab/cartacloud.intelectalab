import type { ReactNode } from 'react';
import { Plato } from '../componentes/Plato';

export function Pantallazo({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <main className="pantallazo">
      <Plato />
      <h1>{titulo}</h1>
      <p>{children}</p>
    </main>
  );
}

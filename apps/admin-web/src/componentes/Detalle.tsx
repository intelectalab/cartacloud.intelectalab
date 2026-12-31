import type { ReactNode } from 'react';

export function Detalle({
  titulo,
  estado,
  datos,
  acciones,
  children,
}: {
  titulo: string;
  estado?: ReactNode;
  datos: readonly { nombre: string; valor: ReactNode }[];
  acciones?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <section className="tarjeta">
      <header className="tarjeta-cabeza">
        <h2>{titulo}</h2>
        {estado !== undefined && <span className="insignia">{estado}</span>}
        {acciones !== undefined && <div className="tarjeta-accion">{acciones}</div>}
      </header>
      <div className="tarjeta-cuerpo">
        <dl className="datos">
          {datos.map(({ nombre, valor }) => (
            <div key={nombre}>
              <dt>{nombre}</dt>
              <dd>{valor}</dd>
            </div>
          ))}
        </dl>
        {children}
      </div>
    </section>
  );
}

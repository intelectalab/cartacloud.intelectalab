import type { ReactNode } from 'react';

const conNegritas = (texto: string): ReactNode[] =>
  texto
    .split(/\*\*(.+?)\*\*/g)
    .map((parte, i) => (i % 2 === 1 ? <strong key={i}>{parte}</strong> : parte));

export function Escrito({ children }: { children: string }) {
  return (
    <div className="escrito">
      {children.split(/\n\s*\n/).map((bloque, i) => {
        const lineas = bloque.trim().split('\n');
        const primera = lineas[0] ?? '';
        if (primera.startsWith('## ') && lineas.length === 1)
          return <h2 key={i}>{conNegritas(primera.slice(3))}</h2>;
        if (primera.startsWith('## '))
          return (
            <div key={i}>
              <h2>{conNegritas(primera.slice(3))}</h2>
              <Escrito>{lineas.slice(1).join('\n')}</Escrito>
            </div>
          );
        if (lineas.every((linea) => linea.trim().startsWith('- ')))
          return (
            <ul key={i}>
              {lineas.map((linea) => (
                <li key={linea}>{conNegritas(linea.trim().slice(2))}</li>
              ))}
            </ul>
          );
        if (primera.startsWith('> '))
          return (
            <blockquote key={i}>
              {conNegritas(lineas.map((linea) => linea.replace(/^>\s?/, '')).join(' '))}
            </blockquote>
          );
        return <p key={i}>{conNegritas(lineas.join(' '))}</p>;
      })}
    </div>
  );
}

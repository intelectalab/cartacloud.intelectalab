export const Placa = ({ rotulo, valor }: { rotulo: string; valor: string | number }) => (
  <p className="placa">
    <span>{rotulo}</span> <strong key={valor}>{valor}</strong>
  </p>
);

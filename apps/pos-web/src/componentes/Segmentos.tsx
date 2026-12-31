export function Segmentos<T extends string | number>({
  nombre,
  opciones,
  valor,
  alElegir,
}: {
  nombre: string;
  opciones: readonly { valor: T; nombre: string }[];
  valor: T;
  alElegir: (valor: T) => void;
}) {
  return (
    <div className="segmentos" role="group" aria-label={nombre}>
      {opciones.map((opcion) => (
        <button
          key={opcion.valor}
          type="button"
          aria-pressed={opcion.valor === valor}
          onClick={() => {
            alElegir(opcion.valor);
          }}
        >
          {opcion.nombre}
        </button>
      ))}
    </div>
  );
}

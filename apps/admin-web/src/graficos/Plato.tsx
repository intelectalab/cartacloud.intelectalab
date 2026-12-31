const TENEDOR = ['M56 100v46a20 20 0 0 0 40 0v-46', 'M76 100v204'];
const CUCHILLO = ['M404 304V100c24 18 30 62 21 104h-21'];

export function Plato() {
  return (
    <svg className="plato" viewBox="0 0 480 400" aria-hidden>
      {[...TENEDOR, ...CUCHILLO].map((trazo) => (
        <path key={trazo} className="plato-linea" d={trazo} pathLength={1} />
      ))}
      <circle className="plato-linea" cx="240" cy="200" r="122" pathLength={1} />
      <circle className="plato-linea plato-interior" cx="240" cy="200" r="84" pathLength={1} />
      <circle className="plato-detalle" cx="240" cy="200" r="122" pathLength={100} />
    </svg>
  );
}

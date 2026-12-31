export function Iniciales({ nombre }: { nombre: string }) {
  const letras = nombre
    .split(/\s+/)
    .slice(0, 2)
    .map((parte) => parte.charAt(0).toUpperCase())
    .join('');
  return (
    <span className="iniciales" aria-hidden>
      {letras}
    </span>
  );
}

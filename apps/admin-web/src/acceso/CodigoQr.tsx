import encodeQR from 'qr';
import { useMemo } from 'react';

export function CodigoQr({ texto, nombre }: { texto: string; nombre: string }) {
  const { lado, camino } = useMemo(() => {
    const filas = encodeQR(texto, 'raw', { border: 4 });
    return {
      lado: filas.length,
      camino: filas
        .flatMap((fila, y) =>
          fila.map((oscuro, x) => (oscuro ? `M${String(x)} ${String(y)}h1v1h-1z` : '')),
        )
        .join(''),
    };
  }, [texto]);
  return (
    <svg
      className="codigo-qr"
      viewBox={`0 0 ${String(lado)} ${String(lado)}`}
      role="img"
      aria-label={nombre}
      shapeRendering="crispEdges"
    >
      <path d={camino} />
    </svg>
  );
}

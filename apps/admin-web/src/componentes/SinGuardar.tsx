import { useEffect } from 'react';
import { useBlocker } from 'react-router';
import { Confirmacion } from './Dialogo';

export function ConfirmarDescarte({
  alDescartar,
  alSeguir,
}: {
  alDescartar: () => void;
  alSeguir: () => void;
}) {
  return (
    <Confirmacion
      titulo="Tienes cambios sin guardar"
      aceptar="Descartar cambios"
      peligro
      alAceptar={alDescartar}
      alCancelar={alSeguir}
    >
      Si sales ahora, se pierde lo que escribiste en esta sección.
    </Confirmacion>
  );
}

export function AvisoSinGuardar({ hay }: { hay: boolean }) {
  const bloqueo = useBlocker(
    ({ currentLocation, nextLocation }) =>
      hay && currentLocation.pathname !== nextLocation.pathname,
  );

  useEffect(() => {
    if (!hay) return;
    const alSalir = (evento: BeforeUnloadEvent) => {
      evento.preventDefault();
    };
    window.addEventListener('beforeunload', alSalir);
    return () => {
      window.removeEventListener('beforeunload', alSalir);
    };
  }, [hay]);

  if (bloqueo.state !== 'blocked') return null;
  return (
    <ConfirmarDescarte
      alDescartar={() => {
        bloqueo.proceed();
      }}
      alSeguir={() => {
        bloqueo.reset();
      }}
    />
  );
}

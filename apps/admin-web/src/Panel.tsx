import { useMemo, type ComponentProps } from 'react';
import { RouterProvider } from 'react-router/dom';
import { ContextoDeToken } from './acceso/contexto';
import type { AlmacenDeToken } from './acceso/token';
import { ContextoDeApi, type Api } from './api/contexto';
import { ProveedorDeAvisos } from './componentes/Avisos';
import { ProveedorDeMarca } from './marca/contexto';

export function Panel({
  api: { cliente, listas },
  almacen,
  enrutador,
}: {
  api: Api;
  almacen: AlmacenDeToken;
  enrutador: ComponentProps<typeof RouterProvider>['router'];
}) {
  const api = useMemo(() => ({ cliente, listas }), [cliente, listas]);
  return (
    <ContextoDeApi value={api}>
      <ContextoDeToken value={almacen}>
        <ProveedorDeMarca>
          <ProveedorDeAvisos>
            <RouterProvider router={enrutador} />
          </ProveedorDeAvisos>
        </ProveedorDeMarca>
      </ContextoDeToken>
    </ContextoDeApi>
  );
}

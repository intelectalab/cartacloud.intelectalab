import { PackageOpen, Plus } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { FormularioConLineas } from '../insumos/FormularioConLineas';
import { lineaVacia, type CampoDeLinea } from '../insumos/lineas';
import { fechaCorta } from '../util/formato';
import { comoOpciones, ESTADOS_DE_PEDIDO, type Pedido } from './tipos';

export interface Central {
  id: number;
  nombre: string;
}

const CANTIDAD: readonly CampoDeLinea[] = [
  {
    clave: 'pedido_mil',
    etiqueta: () => 'Cantidad',
    decimales: 3,
    maximo: 1_000_000_000_000,
    unidad: (insumo) => insumo?.unidad_consumo ?? '',
  },
];

function NuevoPedido({
  local,
  centrales,
  alCerrar,
  alTerminar,
}: {
  local: string;
  centrales: readonly Central[];
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const [unica] = centrales.length === 1 ? centrales : [];
  return (
    <FormularioConLineas
      titulo="Pedir a la cocina central"
      inicial={{ central_id: unica === undefined ? '' : String(unica.id), nota: '' }}
      campos={() => [
        {
          clave: 'central_id',
          etiqueta: 'Cocina central',
          tipo: 'lista',
          numerica: true,
          obligatorio: true,
          opciones: centrales.map(({ id, nombre }) => ({ valor: String(id), nombre })),
        },
      ]}
      camposDeLinea={() => CANTIDAD}
      lineasIniciales={[lineaVacia(CANTIDAD)]}
      agregar="Agregar producto"
      despues={[{ clave: 'nota', etiqueta: 'Nota', tipo: 'parrafo', maximo: 500 }]}
      ruta={RUTAS.pedidosCentral.ruta}
      cuerpoDe={(valores, lineas) => ({ ...valores, local_origen_id: Number(local), lineas })}
      aviso="El pedido llegó a la cocina central."
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    />
  );
}

export function Pedidos({
  local,
  base,
  centrales,
}: {
  local: string | null;
  base: '/insumos' | '/red';
  centrales?: readonly Central[];
}) {
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  const elegibles = (centrales ?? []).filter(({ id }) => String(id) !== local);
  return (
    <>
      <TablaPorCursor<Pedido>
        nombre="pedidos a la cocina central"
        ruta="pedidosCentral"
        parametros={{ local_id: local }}
        version={version}
        icono={PackageOpen}
        vacia="Los pedidos a la cocina central aparecerán aquí"
        filtros={[{ id: 'estado', nombre: 'Estado', opciones: comoOpciones(ESTADOS_DE_PEDIDO) }]}
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `${base}/pedidos/${String(id)}`}
        columnas={[
          { id: 'numero', titulo: 'Pedido', valor: ({ id }) => `N.º ${String(id)}` },
          { id: 'local', titulo: 'Para', valor: (uno) => uno.local },
          { id: 'central', titulo: 'Desde', valor: ({ central }) => central },
          {
            id: 'productos',
            titulo: 'Productos',
            numerica: true,
            valor: ({ productos }) => productos,
          },
          { id: 'fecha', titulo: 'Pedido el', valor: ({ pedido_en }) => fechaCorta(pedido_en) },
          { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_PEDIDO[estado] },
        ]}
        accionPrincipal={
          centrales !== undefined && (
            <Boton
              icono={Plus}
              variante="principal"
              motivo={elegibles.length === 0 ? 'Este local es la cocina central' : null}
              onClick={() => {
                setCreando(true);
              }}
            >
              Nuevo pedido
            </Boton>
          )
        }
      />
      {creando && local !== null && (
        <NuevoPedido
          local={local}
          centrales={elegibles}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
    </>
  );
}

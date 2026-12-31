import { Boxes, ClipboardCheck, PackageMinus, Trash2, Truck, Wallet } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Compras } from '../insumos/Compras';
import { useConsultaSi } from '../insumos/consultas';
import { Conteos } from '../insumos/Conteos';
import { Existencias } from '../insumos/Existencias';
import { Mermas } from '../insumos/Mermas';
import { Producciones } from '../insumos/Producciones';
import type { Conteo, ResumenDeExistencias } from '../insumos/tipos';
import { ElegirLocal } from '../personal/ElegirLocal';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { fechaCorta, soles } from '../util/formato';
import { contar } from './contar';

const MOVER = 'inventario.mover';
const CONTAR = 'inventario.contar';
const COMPRAR = 'compra.registrar';

function CifrasDeInsumos({ version }: { version: number }) {
  const { capacidades } = useSesion();
  const { local, desde, hasta } = useFiltros();
  const mueve = local !== null && capacidades.has(MOVER);
  const cuenta = local !== null && capacidades.has(CONTAR);
  const stock = useConsultaSi<ResumenDeExistencias>(mueve, 'resumenDeExistencias', {
    local_id: local,
  });
  const mermas = usePeticion(
    'resumenDeMermas',
    JSON.stringify([mueve, local, desde, hasta, version]),
    (cliente, senal) =>
      mueve
        ? cliente.leer<{ registros: number; costo_cent: number | null }>(
            RUTAS.resumenDeMermas.ruta,
            { local_id: local, desde, hasta },
            senal,
          )
        : Promise.resolve(null),
  );
  const conteos = usePeticion('conteos', JSON.stringify([cuenta, local]), async (cliente, senal) =>
    cuenta
      ? cliente.listar<Conteo>(
          RUTAS.conteos.ruta,
          { local_id: local },
          { cursor: null, limite: 1 },
          senal,
        )
      : Promise.resolve(null),
  );
  const existencias = stock.tipo === 'lista' ? stock.datos : null;
  const perdido = mermas.tipo === 'lista' ? mermas.datos : null;
  const ultimo = conteos.tipo === 'lista' ? conteos.datos?.datos[0] : undefined;
  const verCostos = capacidades.has('receta.ver_costo');
  const deStock = capacidades.has(MOVER)
    ? [
        ...(verCostos
          ? [
              {
                nombre: 'Valor del stock',
                explica: 'Lo que tienes en almacén, a su costo promedio.',
                destino: '/insumos?ver=stock',
                valor: contar(existencias?.valor_cent, soles),
                icono: Wallet,
              },
            ]
          : []),
        {
          nombre: 'Por comprar',
          explica: 'Insumos con menos stock que su mínimo.',
          destino: '/insumos?ver=comprar',
          valor: contar(existencias?.por_comprar),
          icono: PackageMinus,
        },
        {
          nombre: 'Merma',
          explica: verCostos
            ? 'Lo que costaron los insumos y platos perdidos en estas fechas.'
            : 'Cuántas pérdidas se registraron en estas fechas.',
          destino: '/insumos?ver=mermas',
          valor: verCostos ? contar(perdido?.costo_cent, soles) : contar(perdido?.registros),
          icono: Trash2,
        },
      ]
    : [];
  const deConteo = capacidades.has(CONTAR)
    ? [
        {
          nombre: 'Último conteo',
          explica: 'Cuándo empezó el último conteo de este local.',
          destino: '/insumos?ver=conteos',
          valor: ultimo === undefined ? null : fechaCorta(ultimo.iniciado_en).slice(0, 10),
          icono: ClipboardCheck,
        },
      ]
    : [];
  return <Cifras cifras={[...deStock, ...deConteo]} />;
}

export function Insumos() {
  const { capacidades } = useSesion();
  const { local } = useFiltros();
  const [version, setVersion] = useState(0);
  const conCostos = capacidades.has('receta.ver_costo');
  const delLocal = (
    permiso: string,
    id: string,
    nombre: string,
    para: string,
    contenido: (local: string) => ReactNode,
  ) =>
    capacidades.has(permiso)
      ? [
          {
            id,
            nombre,
            contenido: local === null ? <ElegirLocal para={para} /> : contenido(local),
          },
        ]
      : [];
  return (
    <>
      <CifrasDeInsumos version={version} />
      <Pestanas
        nombre="Insumos"
        pestanas={[
          {
            id: 'insumos',
            nombre: 'Insumos',
            contenido: <ListaDeRecurso recurso="insumos" icono={Boxes} />,
          },
          ...delLocal(MOVER, 'stock', 'Stock', 'ver su stock', (id) => (
            <Existencias local={id} conCostos={conCostos} />
          )),
          ...delLocal(MOVER, 'comprar', 'Por comprar', 'ver qué le falta', (id) => (
            <Existencias local={id} conCostos={conCostos} porComprar />
          )),
          ...delLocal(COMPRAR, 'compras', 'Compras', 'ver sus compras', (id) => (
            <Compras local={id} />
          )),
          ...delLocal(MOVER, 'producciones', 'Producción', 'ver qué produjo', (id) => (
            <Producciones local={id} conCostos={conCostos} />
          )),
          ...delLocal(MOVER, 'mermas', 'Mermas', 'ver sus mermas', (id) => (
            <Mermas
              local={id}
              conCostos={conCostos}
              alCambiar={() => {
                setVersion(version + 1);
              }}
            />
          )),
          ...delLocal(CONTAR, 'conteos', 'Conteo', 'contar su stock', (id) => (
            <Conteos local={id} />
          )),
          ...(capacidades.has(COMPRAR)
            ? [
                {
                  id: 'proveedores',
                  nombre: 'Proveedores',
                  contenido: <ListaDeRecurso recurso="proveedores" icono={Truck} />,
                },
              ]
            : []),
        ]}
      />
    </>
  );
}

import { Boxes, ClipboardCheck, PackageMinus, Trash2, Wallet } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Pedidos, type Central } from '../cadena/Pedidos';
import { Grupos } from '../componentes/Grupos';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { useConsultaSi } from '../insumos/consultas';
import { Conteos } from '../insumos/Conteos';
import { Existencias, POR_DESCARGA } from '../insumos/Existencias';
import { Mermas } from '../insumos/Mermas';
import { Producciones } from '../insumos/Producciones';
import type { Conteo, ResumenDeExistencias, ResumenDeMermas } from '../insumos/tipos';
import { ElegirLocal } from '../personal/ElegirLocal';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { DESCARGAS } from '../recursos/recursos';
import { fechaCorta, soles } from '../util/formato';
import { contar } from './contar';

const MOVER = 'inventario.mover';
const CONTAR = 'inventario.contar';
const EN_LA_LISTA = {
  id: 'activo',
  nombre: 'Estado',
  opciones: [
    { valor: 'true', nombre: 'En uso' },
    { valor: 'false', nombre: 'Archivados' },
  ],
};

function CifrasDeInsumos({
  existencias,
  perdido,
}: {
  existencias: ResumenDeExistencias | null;
  perdido: ResumenDeMermas | null;
}) {
  const { capacidades } = useSesion();
  const { local } = useFiltros();
  const cuenta = local !== null && capacidades.has(CONTAR);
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

function useCentrales(pide: boolean): readonly Central[] {
  const consulta = usePeticion('pedidosCentral', `centrales:${String(pide)}`, (cliente, senal) =>
    pide
      ? cliente.leer<{ datos: Central[] }>(`${RUTAS.pedidosCentral.ruta}/centrales`, {}, senal)
      : Promise.resolve({ datos: [] }),
  );
  return consulta.tipo === 'lista' ? consulta.datos.datos : [];
}

export function Insumos() {
  const { capacidades } = useSesion();
  const { local, desde, hasta } = useFiltros();
  const [version, setVersion] = useState(0);
  const mueve = local !== null && capacidades.has(MOVER);
  const stock = useConsultaSi<ResumenDeExistencias>(mueve, 'resumenDeExistencias', {
    local_id: local,
  });
  const mermas = usePeticion(
    'resumenDeMermas',
    JSON.stringify([mueve, local, desde, hasta, version]),
    (cliente, senal) =>
      mueve
        ? cliente.leer<ResumenDeMermas>(
            RUTAS.resumenDeMermas.ruta,
            { local_id: local, desde, hasta },
            senal,
          )
        : Promise.resolve(null),
  );
  const existencias = stock.tipo === 'lista' ? stock.datos : null;
  const perdido = mermas.tipo === 'lista' ? mermas.datos : null;
  const conCostos = capacidades.has('receta.ver_costo');
  const centrales = useCentrales(capacidades.has(MOVER));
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
      <CifrasDeInsumos existencias={existencias} perdido={perdido} />
      <Pestanas
        nombre="Insumos"
        pestanas={[
          {
            id: 'insumos',
            nombre: 'Insumos',
            contenido: (
              <>
                {existencias !== null && (
                  <Grupos
                    nombre="Cómo se descuentan tus insumos"
                    grupos={existencias.por_modo.map(({ modo, insumos, ejemplos }) => ({
                      nombre: DESCARGAS.find(({ valor }) => valor === modo)?.nombre ?? 'Otro',
                      valor: String(insumos),
                      detalle: ejemplos.length === 0 ? 'Ninguno por ahora' : ejemplos.join(', '),
                      destino: `/insumos?ver=insumos&modo_descarga=${modo}`,
                    }))}
                  />
                )}
                <ListaDeRecurso
                  recurso="insumos"
                  icono={Boxes}
                  filtros={[POR_DESCARGA, EN_LA_LISTA]}
                />
              </>
            ),
          },
          ...delLocal(MOVER, 'stock', 'Stock', 'ver su stock', (id) => (
            <Existencias local={id} conCostos={conCostos} />
          )),
          ...delLocal(MOVER, 'comprar', 'Por comprar', 'ver qué le falta', (id) => (
            <Existencias local={id} conCostos={conCostos} porComprar />
          )),
          ...delLocal(MOVER, 'producciones', 'Producción', 'ver qué produjo', (id) => (
            <Producciones local={id} conCostos={conCostos} />
          )),
          ...delLocal(MOVER, 'mermas', 'Mermas', 'ver sus mermas', (id) => (
            <Mermas
              local={id}
              resumen={perdido}
              conCostos={conCostos}
              alCambiar={() => {
                setVersion(version + 1);
              }}
            />
          )),
          ...delLocal(CONTAR, 'conteos', 'Conteo', 'contar su stock', (id) => (
            <Conteos local={id} />
          )),
          ...(centrales.length === 0
            ? []
            : delLocal(MOVER, 'central', 'Cocina central', 'pedir a la cocina central', (id) => (
                <Pedidos key={id} local={id} base="/insumos" centrales={centrales} />
              ))),
        ]}
      />
    </>
  );
}

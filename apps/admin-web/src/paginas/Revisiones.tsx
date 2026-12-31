import { Calculator, ClockAlert, FileDigit, ListTodo, PackageX } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Cifras, Tarjeta } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useNombres } from '../recursos/useTodo';
import { TIPOS_DE_REVISION, type ResumenDeRevisiones, type Revision } from '../revisiones/tipos';
import { fechaCorta } from '../util/formato';
import { contar } from './contar';

const CIFRAS = [
  {
    tipo: 'calculo_difiere',
    nombre: 'Importes',
    explica: 'Ventas, comprobantes o cierres cuyo cálculo no coincide.',
    icono: Calculator,
  },
  {
    tipo: 'numeracion_irregular',
    nombre: 'Números salteados',
    explica: 'Series donde falta un número o llegó tarde.',
    icono: FileDigit,
  },
  {
    tipo: 'reloj_desfasado',
    nombre: 'Relojes',
    explica: 'Equipos que venden con la hora equivocada.',
    icono: ClockAlert,
  },
  {
    tipo: 'stock_negativo',
    nombre: 'Stock negativo',
    explica: 'Insumos que se vendieron sin tener stock registrado.',
    icono: PackageX,
  },
] as const;

export function Revisiones() {
  const { local } = useFiltros();
  const cajas = useNombres('cajas', { local_id: local });
  const resumen = useConsulta<ResumenDeRevisiones>('resumenDeRevisiones', { local_id: local });
  const datos = resumen.tipo === 'lista' ? resumen.datos : null;
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Por revisar',
            explica: 'Todos los casos que nadie resolvió todavía.',
            destino: '/por-revisar?estado=pendiente',
            icono: ListTodo,
            valor: contar(datos?.pendientes),
          },
          ...CIFRAS.map(({ tipo, ...cifra }) => ({
            ...cifra,
            destino: `/por-revisar?estado=pendiente&tipo=${tipo}`,
            valor: contar(datos === null ? null : (datos.por_tipo[tipo] ?? 0)),
          })),
        ]}
      />
      <Tarjeta
        titulo="Casos"
        explica="CartaCloud nunca cambia una venta. Solo te avisa cuando algo no cuadra."
      >
        <TablaPorCursor<Revision>
          nombre="casos por revisar"
          ruta="revisiones"
          exportar="revisiones"
          parametros={{ local_id: local }}
          sinBusqueda="Usa el filtro"
          icono={ListTodo}
          vacia="No hay nada por revisar"
          claveDe={({ id }) => String(id)}
          destinoDe={({ id }) => `/por-revisar/${String(id)}`}
          filtros={[
            {
              id: 'estado',
              nombre: 'Estado',
              opciones: [
                { valor: 'pendiente', nombre: 'Por revisar' },
                { valor: 'resuelta', nombre: 'Resueltos' },
              ],
            },
            { id: 'tipo', nombre: 'Qué es', opciones: TIPOS_DE_REVISION },
            ...(cajas.size === 0
              ? []
              : [
                  {
                    id: 'caja_id',
                    nombre: 'Caja',
                    opciones: [...cajas].map(([valor, nombre]) => ({ valor, nombre })),
                  },
                ]),
          ]}
          columnas={[
            {
              id: 'titulo',
              titulo: 'Qué es',
              valor: ({ titulo }) => titulo,
              insignia: ({ resuelto_en }) => (resuelto_en === null ? null : 'resuelto'),
            },
            { id: 'paso', titulo: 'Qué pasó', valor: ({ que_paso }) => que_paso },
            { id: 'local', titulo: 'Local', valor: (revision) => revision.local },
            { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
          ]}
        />
      </Tarjeta>
    </>
  );
}

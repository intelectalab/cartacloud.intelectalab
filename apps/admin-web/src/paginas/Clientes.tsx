import { Contact, Gift, HandCoins, Hourglass } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { ESTADOS_DE_TARJETA, type TarjetaDeRegalo } from '../clientes/tipos';
import { Puntos } from '../clientes/Puntos';
import { useSesion } from '../estructura/sesion';
import { Contador } from '../graficos/Contador';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { fechaCorta, soles } from '../util/formato';

interface Pasivo {
  saldo_total_cent: number;
  saldo_vencido_cent: number;
}

function LoQueSeDebe() {
  const consulta = useConsulta<Pasivo>('tarjetasDeRegalo');
  const datos = consulta.tipo === 'lista' ? consulta.datos : undefined;
  const cifra = (valor: number | undefined) =>
    valor === undefined ? {} : { valor: <Contador valor={valor} formato={soles} /> };
  return (
    <Cifras
      cifras={[
        {
          nombre: 'Por consumir',
          explica: 'Lo que debes en consumo por tarjetas de regalo. Todavía no es venta.',
          destino: '/caja?ver=regalo',
          icono: HandCoins,
          ...cifra(datos?.saldo_total_cent),
        },
        {
          nombre: 'Vencido sin usar',
          explica: 'Saldo de tarjetas que pasaron su fecha. Ya no se puede consumir.',
          destino: '/clientes?ver=tarjetas',
          icono: Hourglass,
          ...cifra(datos?.saldo_vencido_cent),
        },
      ]}
    />
  );
}

const Tarjetas = () => (
  <TablaPorCursor<TarjetaDeRegalo>
    nombre="tarjetas de regalo"
    ruta="tarjetas"
    parametros={{}}
    sinBusqueda="Ábrelas desde la lista"
    icono={Gift}
    vacia="Tus tarjetas de regalo aparecerán aquí"
    columnas={[
      { id: 'terminacion', titulo: 'Termina en', valor: ({ terminacion }) => terminacion },
      {
        id: 'saldo',
        titulo: 'Saldo',
        numerica: true,
        valor: ({ saldo_cent }) => saldo_cent,
        celda: ({ saldo_cent }) => soles(saldo_cent),
      },
      {
        id: 'vence',
        titulo: 'Vence',
        valor: ({ vence_en }) => (vence_en === null ? 'No vence' : fechaCorta(vence_en)),
      },
      { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_TARJETA[estado] },
      { id: 'creada', titulo: 'Emitida', valor: ({ creada_en }) => fechaCorta(creada_en) },
    ]}
    claveDe={({ id }) => String(id)}
    destinoDe={({ id }) => `/clientes/tarjetas/${String(id)}`}
  />
);

export function Clientes() {
  const { capacidadesDeEmpresa } = useSesion();
  return (
    <>
      {capacidadesDeEmpresa.has('reporte.financiero') && <LoQueSeDebe />}
      <Pestanas
        nombre="Clientes"
        pestanas={[
          {
            id: 'clientes',
            nombre: 'Clientes',
            contenido: <ListaDeRecurso recurso="clientes" icono={Contact} />,
          },
          { id: 'tarjetas', nombre: 'Tarjetas de regalo', contenido: <Tarjetas /> },
          { id: 'puntos', nombre: 'Puntos', contenido: <Puntos /> },
        ]}
      />
    </>
  );
}

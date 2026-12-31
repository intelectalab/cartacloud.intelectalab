import { Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { canalDe } from '../recursos/recursos';
import { listarTodo, useNombres } from '../recursos/useTodo';
import { fechaCorta, soles } from '../util/formato';
import { AnularPrecio } from './AnularPrecio';
import { NuevoPrecio } from './NuevoPrecio';
import { preciosPorPlato, type PreciosDeUnPlato } from './preciosPorPlato';
import type { ListaDePrecio, Precio } from './tipos';

function Precios({ lista }: { lista: string }) {
  const nombres = useNombres('productos');
  const [creando, setCreando] = useState(false);
  const [anulando, setAnulando] = useState<Precio | null>(null);
  const [version, setVersion] = useState(0);
  const consulta = usePeticion(
    'listasDePrecio',
    JSON.stringify([lista, version]),
    (cliente, senal) =>
      listarTodo<Precio>(cliente, `${RUTAS.listasDePrecio.ruta}/${lista}/precios`, {}, senal),
  );
  const terminar = () => {
    setCreando(false);
    setAnulando(null);
    setVersion(version + 1);
  };
  const nombreDelPlato = ({ producto }: PreciosDeUnPlato) =>
    nombres.get(String(producto)) ?? 'Plato';
  return (
    <Tarjeta
      titulo="Precios"
      explica="Un precio no se corrige: se crea otro que lo reemplaza. Solo se anula el que todavía no empieza."
    >
      <TablaCompleta<PreciosDeUnPlato>
        nombre="precios"
        consulta={consulta}
        filasDe={consulta.tipo === 'lista' ? preciosPorPlato(consulta.datos) : []}
        vacia="Los precios de esta lista aparecerán aquí"
        icono={Tags}
        claveDe={({ producto }) => String(producto)}
        destinoDe={({ producto }) => `/carta/platos/${String(producto)}`}
        columnas={[
          { id: 'plato', titulo: 'Plato', valor: nombreDelPlato },
          {
            id: 'precio',
            titulo: 'Precio',
            numerica: true,
            valor: ({ actual }) => actual?.precio_cent ?? null,
            celda: ({ actual }) => (actual === null ? 'Aún no empieza' : soles(actual.precio_cent)),
          },
          {
            id: 'desde',
            titulo: 'Desde',
            valor: ({ actual }) => actual?.vigente_desde ?? null,
            celda: ({ actual }) => (actual === null ? '–' : fechaCorta(actual.vigente_desde)),
          },
          {
            id: 'proximo',
            titulo: 'Próximo precio',
            valor: ({ proximo }) => proximo?.precio_cent ?? null,
            celda: ({ proximo }) =>
              proximo === null
                ? '–'
                : `${soles(proximo.precio_cent)} el ${fechaCorta(proximo.vigente_desde)}`,
          },
        ]}
        accionesDe={({ proximo }) => [
          {
            tipo: 'archivar',
            nombre: 'Anular el próximo precio',
            motivo: proximo === null ? 'No tiene un precio programado' : null,
            alUsar: () => {
              setAnulando(proximo);
            },
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Nuevo precio
          </Boton>
        }
      />
      {creando && (
        <NuevoPrecio
          lista={lista}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={terminar}
        />
      )}
      {anulando !== null && (
        <AnularPrecio
          precio={anulando}
          alCerrar={() => {
            setAnulando(null);
          }}
          alTerminar={terminar}
        />
      )}
    </Tarjeta>
  );
}

export function DetalleDeLista() {
  const { id = '' } = useParams();
  const { locales } = useSesion();
  const consulta = useConsulta<ListaDePrecio>('listasDePrecio', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus precios aparecerán aquí">
      {(lista) => (
        <>
          <Detalle
            titulo={lista.nombre}
            datos={[
              { nombre: 'Se usa en', valor: canalDe(lista.canal) },
              {
                nombre: 'Local',
                valor:
                  lista.local_id === null
                    ? 'Todos los locales'
                    : (locales.find((local) => local.id === String(lista.local_id))?.nombre ??
                      'Otro local'),
              },
            ]}
            acciones={
              <AccionesDeRecurso
                recurso="listasDePrecio"
                fila={lista}
                alCambiar={() => {
                  if (consulta.tipo === 'lista') consulta.recargar();
                }}
              />
            }
          />
          <Precios key={id} lista={id} />
        </>
      )}
    </SegunConsulta>
  );
}

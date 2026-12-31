import { KeyRound, Printer, Server, Unplug } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import { useParams } from 'react-router';
import { useSesion } from '../estructura/sesion';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta } from '../util/formato';
import { ActivarNodo } from './ActivarNodo';
import { ImpresoraDelNodo } from './ImpresoraDelNodo';
import { estadoDelNodo, type LocalConNodo } from './tipos';

const CADA_MS = 15_000;

function datosDe({ nodo, codigo_vence_en }: LocalConNodo) {
  if (nodo === null) {
    return [
      { nombre: 'Computadora', valor: 'Sin activar' },
      ...(codigo_vence_en === null
        ? []
        : [{ nombre: 'Código sin usar', valor: `Vence el ${fechaCorta(codigo_vence_en)}` }]),
    ];
  }
  return [
    {
      nombre: 'Última conexión',
      valor:
        nodo.ultimo_contacto === null ? 'Todavía no se conecta' : fechaCorta(nodo.ultimo_contacto),
    },
    { nombre: 'Activado', valor: fechaCorta(nodo.registrado_en) },
    ...(nodo.ip_local === null
      ? []
      : [{ nombre: 'Dirección en la red del local', valor: nodo.ip_local }]),
    ...(nodo.version === null ? [] : [{ nombre: 'Versión', valor: nodo.version }]),
  ];
}

function Ficha({ local, recargar }: { local: LocalConNodo; recargar: () => void }) {
  const avisar = useAvisar();
  const { capacidades } = useSesion();
  const [abierto, setAbierto] = useState<'codigo' | 'retiro' | null>(null);
  const { nodo } = local;
  const alPasarElTiempo = useEffectEvent(recargar);
  useEffect(() => {
    const reloj = setInterval(() => {
      alPasarElTiempo();
    }, CADA_MS);
    return () => {
      clearInterval(reloj);
    };
  }, []);
  return (
    <>
      <Detalle
        titulo={local.local}
        estado={estadoDelNodo(local)}
        datos={datosDe(local)}
        acciones={
          nodo === null ? (
            <Boton
              icono={KeyRound}
              variante="principal"
              onClick={() => {
                setAbierto('codigo');
              }}
            >
              Activar programa
            </Boton>
          ) : (
            <Boton
              icono={Unplug}
              onClick={() => {
                setAbierto('retiro');
              }}
            >
              Retirar programa
            </Boton>
          )
        }
      />
      {nodo !== null && (
        <Tarjeta
          titulo="Impresoras"
          explica="Se crean en Cocina e impresión. Aquí ves cómo está cada una y puedes imprimir una prueba."
        >
          {nodo.impresoras.length === 0 ? (
            <Vacio icono={Printer} titulo="Crea tus impresoras en Cocina e impresión" />
          ) : (
            <ul className="renglones">
              {nodo.impresoras.map((impresora) => (
                <ImpresoraDelNodo
                  key={impresora.id}
                  impresora={impresora}
                  encendido={nodo.encendido}
                  puedeProbar={capacidades.has('configuracion.editar')}
                />
              ))}
            </ul>
          )}
        </Tarjeta>
      )}
      {nodo !== null && nodo.impresoras_del_sistema.length > 0 && (
        <Tarjeta
          titulo="Instaladas en la computadora"
          explica="Para usar una conectada por cable USB, escribe su nombre tal como aparece aquí al crear la impresora."
        >
          <ul className="renglones">
            {nodo.impresoras_del_sistema.map((nombre) => (
              <li key={nombre}>
                <span className="renglon-icono">
                  <Printer size={19} aria-hidden />
                </span>
                {nombre}
              </li>
            ))}
          </ul>
        </Tarjeta>
      )}
      {abierto === 'codigo' && (
        <ActivarNodo
          local={local}
          alCerrar={() => {
            setAbierto(null);
            recargar();
          }}
        />
      )}
      {abierto === 'retiro' && nodo !== null && (
        <ConfirmarConMotivo
          titulo="Retirar este programa"
          aceptar="Retirar"
          minimo={10}
          ruta={`${RUTAS.nodos.ruta}/${nodo.id}/retiro`}
          alCerrar={() => {
            setAbierto(null);
          }}
          alTerminar={() => {
            setAbierto(null);
            avisar('bien', 'El programa quedó retirado.');
            recargar();
          }}
        >
          Hazlo si vas a cambiar de computadora. Desde ese momento no imprimirá comandas ni unirá a
          los mozos con la caja hasta que actives otra.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeNodo() {
  const { id = '' } = useParams();
  const consulta = useConsulta<{ datos: LocalConNodo[] }>('nodos', { local_id: Number(id) });
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {({ datos: [local] }) =>
        local === undefined ? (
          <Vacio icono={Server} titulo="No encontramos ese local" />
        ) : (
          <Ficha
            local={local}
            recargar={() => {
              if (consulta.tipo === 'lista') consulta.recargar();
            }}
          />
        )
      }
    </SegunConsulta>
  );
}

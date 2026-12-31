import { Download, MapPin, Megaphone, Plus, ShieldCheck, UserX, X } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { comoProblema, useApi, useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { documentoDe } from '../recursos/recursos';
import { fechaCorta, soles } from '../util/formato';
import { PuntosDelCliente } from './PuntosDelCliente';
import type { Cliente, Consentimiento } from './tipos';

interface Propiedades {
  cliente: Cliente;
  recargar: () => void;
}

const FINALIDADES = [
  { id: 'servicio', nombre: 'Usar sus datos para atenderlo', icono: ShieldCheck },
  { id: 'marketing', nombre: 'Enviarle promociones', icono: Megaphone },
] as const;
const CANALES = [
  { valor: 'presencial', nombre: 'En el local' },
  { valor: 'telefono', nombre: 'Por teléfono' },
  { valor: 'correo', nombre: 'Por correo' },
  { valor: 'whatsapp', nombre: 'Por WhatsApp' },
  { valor: 'web', nombre: 'En la página web' },
];
const CANAL: DefinicionDeCampo = {
  clave: 'canal',
  etiqueta: 'Cómo lo dijo',
  tipo: 'lista',
  opciones: CANALES,
  obligatorio: true,
};
const TEXTO: DefinicionDeCampo = {
  clave: 'texto_aceptado',
  etiqueta: 'Texto que aceptó',
  tipo: 'parrafo',
  maximo: 2000,
  obligatorio: true,
  ayuda: 'Cópialo tal como lo leyó o firmó. Queda guardado como prueba.',
};
const DIRECCION: DefinicionDeCampo[] = [
  {
    clave: 'direccion',
    etiqueta: 'Dirección',
    tipo: 'texto',
    obligatorio: true,
    maximo: 300,
  },
  { clave: 'referencia', etiqueta: 'Referencia', tipo: 'texto', maximo: 300 },
];

function Direcciones({ cliente, recargar }: Propiedades) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState(false);
  const base = `${RUTAS.clientes.ruta}/${String(cliente.id)}/direcciones`;
  const quitar = async (id: number) => {
    const hecho = await enviar(
      'crear',
      `${base}/${String(id)}/retiro`,
      undefined,
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) return;
    avisar('bien', 'Quitaste la dirección.');
    recargar();
  };
  return (
    <Tarjeta
      titulo="Direcciones"
      accion={
        <Boton
          icono={Plus}
          onClick={() => {
            setAbierto(true);
          }}
        >
          Agregar
        </Boton>
      }
    >
      {cliente.direcciones.length === 0 ? (
        <Vacio icono={MapPin} titulo="Sin direcciones" />
      ) : (
        <ul className="renglones">
          {cliente.direcciones.map(({ id, direccion, referencia }) => (
            <li key={id}>
              <span className="renglon-icono">
                <MapPin size={19} aria-hidden />
              </span>
              <span className="recortado">
                {direccion}
                {referencia !== null && <small>{referencia}</small>}
              </span>
              <Boton
                icono={X}
                nombre={`Quitar ${direccion}`}
                variante="tenue"
                motivo={enviando ? 'Guardando' : null}
                onClick={() => {
                  void quitar(id);
                }}
              />
            </li>
          ))}
        </ul>
      )}
      {abierto && (
        <FormularioCorto
          titulo="Agregar dirección"
          campos={DIRECCION}
          ruta={base}
          hecho="La dirección quedó guardada."
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

function Permisos({ cliente, recargar }: Propiedades) {
  const [abierto, setAbierto] = useState<Consentimiento['finalidad'] | null>(null);
  const dado = (finalidad: string) =>
    cliente.consentimientos.find((uno) => uno.finalidad === finalidad);
  const retira = abierto !== null && dado(abierto)?.otorgado === true;
  const cerrar = () => {
    setAbierto(null);
  };
  return (
    <Tarjeta
      titulo="Sus permisos"
      explica="La ley pide guardar cada permiso por separado, con su fecha y el texto que aceptó."
    >
      <ul className="renglones">
        {FINALIDADES.map(({ id, nombre, icono: Icono }) => {
          const actual = dado(id);
          return (
            <li key={id} className={actual?.otorgado ? undefined : 'renglon-apagado'}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              <span className="recortado">
                {nombre}
                <small>
                  {actual === undefined
                    ? 'No lo ha dado'
                    : `${actual.otorgado ? 'Lo dio' : 'Lo retiró'} el ${fechaCorta(actual.registrado_en)}`}
                </small>
              </span>
              <Boton
                onClick={() => {
                  setAbierto(id);
                }}
              >
                {actual?.otorgado ? 'Retirar' : 'Registrar'}
              </Boton>
            </li>
          );
        })}
      </ul>
      {abierto !== null && (
        <FormularioCorto
          titulo={retira ? 'Retirar permiso' : 'Registrar permiso'}
          campos={retira ? [CANAL] : [CANAL, TEXTO]}
          ruta={`${RUTAS.clientes.ruta}/${String(cliente.id)}/consentimientos`}
          hecho={retira ? 'El permiso quedó retirado.' : 'El permiso quedó registrado.'}
          cuerpoDe={(valores) => ({ ...valores, finalidad: abierto, otorgado: !retira })}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

function descargar(contenido: unknown, nombre: string) {
  const enlace = document.createElement('a');
  enlace.href = URL.createObjectURL(
    new Blob([JSON.stringify(contenido, null, 2)], { type: 'application/json' }),
  );
  enlace.download = nombre;
  enlace.click();
  URL.revokeObjectURL(enlace.href);
}

function SusDatos({ cliente, recargar }: Propiedades) {
  const { cliente: api } = useApi();
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [eliminando, setEliminando] = useState(false);
  const [bajando, setBajando] = useState(false);
  const ruta = `${RUTAS.clientes.ruta}/${String(cliente.id)}`;
  const exportar = async () => {
    setBajando(true);
    try {
      descargar(
        await api.leer(`${ruta}/exportacion`),
        `datos-de-cliente-${String(cliente.id)}.json`,
      );
    } catch (motivo) {
      avisar('mal', comoProblema(motivo).detalle);
    } finally {
      setBajando(false);
    }
  };
  const eliminar = async () => {
    if ((await enviar('crear', `${ruta}/anonimizacion`, undefined)) === null) return;
    setEliminando(false);
    avisar('bien', 'Sus datos quedaron eliminados.');
    recargar();
  };
  return (
    <Tarjeta
      titulo="Si pide sus datos"
      explica="Toda persona puede pedirte una copia de sus datos o que los elimines."
    >
      <div className="acciones-varias">
        <Boton
          icono={Download}
          motivo={bajando ? 'Preparando' : null}
          onClick={() => {
            void exportar();
          }}
        >
          Descargar copia
        </Boton>
        <Boton
          icono={UserX}
          onClick={() => {
            setEliminando(true);
          }}
        >
          Eliminar datos
        </Boton>
      </div>
      {eliminando && (
        <Confirmacion
          titulo="Eliminar sus datos"
          aceptar="Eliminar"
          peligro
          motivo={enviando ? 'Guardando' : null}
          alAceptar={() => {
            void eliminar();
          }}
          alCancelar={() => {
            setEliminando(false);
          }}
        >
          <p>
            Se borran su nombre, documento, teléfono, correo y direcciones. No se puede deshacer.
            Sus ventas y comprobantes se conservan.
          </p>
          <AvisoDeProblema problema={problema} />
        </Confirmacion>
      )}
    </Tarjeta>
  );
}

function Ficha({ cliente, recargar }: Propiedades) {
  const { capacidadesDeEmpresa } = useSesion();
  const { visitas, total_cent, ultima_visita } = cliente.consumo;
  if (cliente.anonimizado_en !== null) {
    return (
      <section className="tarjeta">
        <Vacio icono={UserX} titulo="Los datos de esta persona se eliminaron">
          Lo pidió el {fechaCorta(cliente.anonimizado_en)}.
        </Vacio>
      </section>
    );
  }
  return (
    <>
      <Detalle
        titulo={cliente.nombre ?? 'Cliente'}
        datos={[
          { nombre: 'Documento', valor: documentoDe(cliente) },
          { nombre: 'Teléfono', valor: cliente.telefono ?? 'Sin dato' },
          { nombre: 'Correo', valor: cliente.correo ?? 'Sin dato' },
          { nombre: 'Visitas', valor: String(visitas) },
          { nombre: 'Ha consumido', valor: soles(total_cent) },
          {
            nombre: 'Última visita',
            valor: ultima_visita === null ? 'Sin visitas' : fechaCorta(ultima_visita),
          },
        ]}
        acciones={<AccionesDeRecurso recurso="clientes" fila={cliente} alCambiar={recargar} />}
      />
      <div className="bloques">
        <PuntosDelCliente cliente={cliente.id} />
        <Permisos cliente={cliente} recargar={recargar} />
        <Direcciones cliente={cliente} recargar={recargar} />
        {capacidadesDeEmpresa.has('datos.exportar') && (
          <SusDatos cliente={cliente} recargar={recargar} />
        )}
      </div>
    </>
  );
}

export function DetalleDeCliente() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Cliente>('clientes', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(cliente) => (
        <Ficha
          key={cliente.id}
          cliente={cliente}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

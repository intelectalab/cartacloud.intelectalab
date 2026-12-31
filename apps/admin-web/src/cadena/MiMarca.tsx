import { BookOpen, Eye, EyeOff, Handshake, KeyRound, Unplug } from 'lucide-react';
import { useState } from 'react';
import { useConsulta, useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { Campo } from '../formulario/Campo';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { PanelDeEnvio } from './PanelDeEnvio';
import type { CambioDeCarta, CartaRecibida, Marca } from './tipos';

interface Condiciones {
  marca: string;
  regalia_bp: number;
  marketing_bp: number;
  desde: string;
  vence_en: string;
}

const CODIGO = {
  clave: 'codigo',
  etiqueta: 'Código de invitación',
  tipo: 'texto',
  maximo: 40,
  obligatorio: true,
  ayuda: 'Te lo envía la marca. Solo sirve para tu RUC.',
} as const;

const COMPARTIR = {
  clave: 'comparte_reportes',
  etiqueta: 'Compartir mis ventas con la marca',
  tipo: 'interruptor',
  ayuda:
    'La marca verá solo totales: venta neta, número de cuentas y ticket promedio. Nunca tus clientes, costos ni personal.',
} as const;

const TIPOS: Record<CambioDeCarta['tipo'], string> = {
  categoria: 'Categoría',
  grupo: 'Grupo de opciones',
  opcion: 'Opción',
  producto: 'Plato',
};

const CAMBIOS: Record<CambioDeCarta['cambio'], string> = {
  nuevo: 'Se agrega',
  cambia: 'Cambia',
  se_archiva: 'Se archiva',
};

function Unirse({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [codigo, setCodigo] = useState('');
  const [comparte, setComparte] = useState(false);
  const [condiciones, setCondiciones] = useState<Condiciones | null>(null);
  const seguir = async () => {
    const enviado = codigo.trim();
    if (condiciones === null) {
      const leida = await enviar('crear', `${RUTAS.miMarca.ruta}/invitacion`, { codigo: enviado });
      if (leida !== null) setCondiciones(leida.respuesta as Condiciones);
      return;
    }
    const hecho = await enviar('crear', RUTAS.miMarca.ruta, {
      codigo: enviado,
      comparte_reportes: comparte,
    });
    if (hecho === null) return;
    avisar('bien', `Tu empresa ya es parte de ${condiciones.marca}.`);
    alTerminar();
  };
  return (
    <PanelDeEnvio
      titulo="Unirme a una marca"
      guardar={condiciones === null ? 'Ver condiciones' : 'Aceptar y unirme'}
      motivo={codigo.trim() === '' ? 'Escribe el código' : null}
      enviando={enviando}
      problema={problema}
      conCambios={codigo !== ''}
      alEnviar={() => {
        void seguir();
      }}
      alCerrar={alCerrar}
    >
      {condiciones === null ? (
        <Campo
          campo={CODIGO}
          valor={codigo}
          error={problema?.campos['codigo']}
          alCambiar={(texto) => {
            setCodigo(String(texto));
          }}
        />
      ) : (
        <>
          <dl className="datos">
            {[
              ['Marca', condiciones.marca],
              ['Regalía', `${porcentaje(condiciones.regalia_bp)} de tu venta neta`],
              ['Marketing', `${porcentaje(condiciones.marketing_bp)} de tu venta neta`],
              ['Desde', fechaCorta(condiciones.desde)],
            ].map(([nombre, valor]) => (
              <div key={nombre}>
                <dt>{nombre}</dt>
                <dd>{valor}</dd>
              </div>
            ))}
          </dl>
          <Campo
            campo={COMPARTIR}
            valor={comparte}
            alCambiar={(valor) => {
              setComparte(valor === true);
            }}
          />
          <p>Puedes cambiarlo después. Tu carta y tus datos siguen siendo tuyos.</p>
        </>
      )}
    </PanelDeEnvio>
  );
}

function CartaDeLaMarca({ marca, alAdoptar }: { marca: Marca; alAdoptar: () => void }) {
  const ruta = `${RUTAS.miMarca.ruta}/carta`;
  const consulta = usePeticion('miMarca', ruta, (cliente, senal) =>
    cliente.leer<CartaRecibida>(ruta, {}, senal),
  );
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [confirmar, setConfirmar] = useState(false);
  const carta = consulta.tipo === 'lista' ? consulta.datos.carta : null;
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const adoptar = async (numero: number) => {
    setConfirmar(false);
    const hecho = await enviar('crear', ruta, { numero }, ({ codigo }) => {
      if (codigo === 'carta_cambio') recargar();
    });
    if (hecho === null) return;
    avisar('bien', 'Tu carta ya tiene los cambios de la marca.');
    recargar();
    alAdoptar();
  };
  const alDia = carta !== null && carta.cambios.length === 0 && marca.carta_numero === carta.numero;
  return (
    <Tarjeta
      titulo="Carta de la marca"
      explica="Mira qué cambiará antes de adoptarla. Los platos que creaste tú no se tocan."
      accion={
        carta !== null && (
          <Boton
            icono={BookOpen}
            variante="principal"
            motivo={enviando ? 'Guardando' : alDia ? 'Tu carta está al día' : null}
            onClick={() => {
              setConfirmar(true);
            }}
          >
            {`Adoptar carta N.º ${String(carta.numero)}`}
          </Boton>
        )
      }
    >
      <AvisoDeProblema problema={problema} />
      <TablaCompleta<CambioDeCarta>
        nombre="cambios de la carta"
        consulta={consulta}
        filasDe={carta?.cambios ?? []}
        icono={BookOpen}
        vacia={carta === null ? 'La marca todavía no publica su carta' : 'Tu carta está al día'}
        claveDe={({ tipo, nombre, cambio }) => `${tipo}-${cambio}-${nombre}`}
        sinDetalle="Esta fila ya muestra todo su detalle"
        columnas={[
          { id: 'nombre', titulo: 'Nombre', valor: ({ nombre }) => nombre },
          { id: 'tipo', titulo: 'Qué es', valor: ({ tipo }) => TIPOS[tipo] },
          { id: 'cambio', titulo: 'Qué pasará', valor: ({ cambio }) => CAMBIOS[cambio] },
          {
            id: 'precio',
            titulo: 'Precio',
            numerica: true,
            valor: ({ precio_cent }) => precio_cent,
            celda: ({ precio_cent }) => (precio_cent === null ? '–' : soles(precio_cent)),
          },
        ]}
      />
      {confirmar && carta !== null && (
        <Confirmacion
          titulo={`Adoptar la carta N.º ${String(carta.numero)}`}
          aceptar="Adoptar"
          alCancelar={() => {
            setConfirmar(false);
          }}
          alAceptar={() => {
            void adoptar(carta.numero);
          }}
        >
          <p>
            Tus locales venderán con estos platos y precios. Lo que la marca retiró se archiva, no
            se borra.
          </p>
        </Confirmacion>
      )}
    </Tarjeta>
  );
}

function Ficha({ marca, recargar }: { marca: Marca; recargar: () => void }) {
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [abierto, setAbierto] = useState<'compartir' | 'dejar' | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const comparte = marca.comparte_reportes;
  const cambiar = async () => {
    cerrar();
    const cuerpo = { comparte_reportes: !comparte };
    if ((await enviar('modificar', RUTAS.miMarca.ruta, cuerpo)) === null) return;
    avisar('bien', comparte ? 'La marca ya no ve tus ventas.' : 'La marca ya ve tus totales.');
    recargar();
  };
  return (
    <div className="bloques">
      <Detalle
        titulo={marca.nombre}
        datos={[
          { nombre: 'Unida desde', valor: fechaCorta(marca.unida_en) },
          {
            nombre: 'Regalía',
            valor: marca.regalia_bp === null ? 'Sin dato' : porcentaje(marca.regalia_bp),
          },
          {
            nombre: 'Marketing',
            valor: marca.marketing_bp === null ? 'Sin dato' : porcentaje(marca.marketing_bp),
          },
          {
            nombre: 'Regalías desde',
            valor: marca.desde === null ? 'Sin dato' : fechaCorta(marca.desde),
          },
          { nombre: 'Comparte sus ventas', valor: comparte ? 'Sí, solo totales' : 'No' },
          {
            nombre: 'Carta en uso',
            valor:
              marca.carta_numero === null || marca.carta_adoptada_en === null
                ? 'Todavía no adoptas la de la marca'
                : `N.º ${String(marca.carta_numero)}, desde ${fechaCorta(marca.carta_adoptada_en)}`,
          },
        ]}
        acciones={
          <>
            <Boton
              icono={Unplug}
              onClick={() => {
                setAbierto('dejar');
              }}
            >
              Dejar la marca
            </Boton>
            <Boton
              icono={comparte ? EyeOff : Eye}
              motivo={enviando ? 'Guardando' : null}
              onClick={() => {
                setAbierto('compartir');
              }}
            >
              {comparte ? 'Dejar de compartir' : 'Compartir mis ventas'}
            </Boton>
          </>
        }
      >
        <AvisoDeProblema problema={problema} />
      </Detalle>
      <CartaDeLaMarca marca={marca} alAdoptar={recargar} />
      {abierto === 'compartir' && (
        <Confirmacion
          titulo={comparte ? 'Dejar de compartir tus ventas' : 'Compartir tus ventas'}
          aceptar={comparte ? 'Dejar de compartir' : 'Compartir'}
          alCancelar={cerrar}
          alAceptar={() => {
            void cambiar();
          }}
        >
          <p>
            {comparte
              ? 'La marca no podrá ver tus ventas ni calcular tu regalía desde el sistema.'
              : 'La marca verá tu venta neta, el número de cuentas y el ticket promedio. Nunca tus clientes, costos ni personal.'}
          </p>
        </Confirmacion>
      )}
      {abierto === 'dejar' && (
        <ConfirmarConMotivo
          titulo={`Dejar ${marca.nombre}`}
          aceptar="Dejar la marca"
          ruta={`${RUTAS.miMarca.ruta}/baja`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'Tu empresa ya no pertenece a la marca.');
            cerrar();
            recargar();
          }}
        >
          Conservas tus platos y tus ventas. Dejarás de recibir su carta y la marca ya no verá tus
          totales.
        </ConfirmarConMotivo>
      )}
    </div>
  );
}

export function MiMarca() {
  const consulta = useConsulta<{ marca: Marca | null }>('miMarca');
  const [uniendo, setUniendo] = useState(false);
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  return (
    <SegunConsulta consulta={consulta} icono={Handshake} espera="Tu marca aparecerá aquí">
      {({ marca }) =>
        marca === null ? (
          <Tarjeta
            titulo="Mi marca"
            explica="Úsalo si tu empresa es franquicia de otra que también trabaja con este sistema."
          >
            <Vacio
              icono={Handshake}
              titulo="Tu empresa no es franquicia de ninguna marca"
              accion={
                <Boton
                  icono={KeyRound}
                  variante="principal"
                  onClick={() => {
                    setUniendo(true);
                  }}
                >
                  Tengo un código
                </Boton>
              }
            />
            {uniendo && (
              <Unirse
                alCerrar={() => {
                  setUniendo(false);
                }}
                alTerminar={() => {
                  setUniendo(false);
                  recargar();
                }}
              />
            )}
          </Tarjeta>
        ) : (
          <Ficha marca={marca} recargar={recargar} />
        )
      }
    </SegunConsulta>
  );
}

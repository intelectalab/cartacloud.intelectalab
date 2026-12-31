import { FileSpreadsheet, Handshake, MailPlus, Plus, Store } from 'lucide-react';
import { useState } from 'react';
import { useEnvio, type Consulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Confirmacion, PanelLateral } from '../componentes/Dialogo';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { TablaCompleta, TablaPorCursor } from '../componentes/tabla/conexiones';
import { Campo } from '../formulario/Campo';
import {
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
} from '../formulario/campos';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { PanelDeEnvio } from './PanelDeEnvio';
import { Segmentos } from './Segmentos';
import type {
  Franquicia,
  FranquiciaComparada,
  Invitacion,
  Regalia,
  ReporteDeFranquicias,
} from './tipos';

export const CAMPOS_DE_FRANQUICIA = [
  { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', maximo: 120, obligatorio: true },
  {
    clave: 'regalia_bp',
    etiqueta: 'Regalía',
    tipo: 'decimal',
    decimales: 2,
    maximo: 10000,
    unidad: '% de la venta neta',
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'marketing_bp',
    etiqueta: 'Marketing',
    tipo: 'decimal',
    decimales: 2,
    maximo: 10000,
    unidad: '% de la venta neta',
    obligatorio: true,
    mitad: true,
  },
] as const satisfies readonly DefinicionDeCampo[];

const CAMPOS_DE_INVITACION: readonly DefinicionDeCampo[] = [
  {
    clave: 'ruc',
    etiqueta: 'RUC de la empresa',
    tipo: 'texto',
    maximo: 11,
    obligatorio: true,
    patron: { regla: /^\d{11}$/, mensaje: 'El RUC tiene 11 cifras.' },
    ayuda: 'Solo esa empresa podrá usar el código.',
  },
  ...CAMPOS_DE_FRANQUICIA,
  {
    clave: 'desde',
    etiqueta: 'Regalías desde',
    tipo: 'fecha',
    obligatorio: true,
    ayuda: 'El primer día cuyas ventas cuentan para la regalía.',
  },
];

function Invitar({ alCerrar, alTerminar }: { alCerrar: () => void; alTerminar: () => void }) {
  const { enviar, enviando, problema } = useEnvio();
  const [borrador, setBorrador] = useState<Borrador>({});
  const [errores, setErrores] = useState<Errores>({});
  const [creada, setCreada] = useState<{ codigo: string; vence_en: string } | null>(null);
  const invitar = async () => {
    const leido = desdeBorrador(CAMPOS_DE_INVITACION, borrador);
    setErrores(leido.errores);
    if (Object.keys(leido.errores).length > 0) return;
    const hecho = await enviar('crear', `${RUTAS.franquicias.ruta}/invitaciones`, leido.valores);
    if (hecho !== null) setCreada(hecho.respuesta as { codigo: string; vence_en: string });
  };
  if (creada !== null) {
    return (
      <PanelLateral
        titulo="Código de invitación"
        alCerrar={alTerminar}
        pie={
          <Boton variante="principal" onClick={alTerminar}>
            Ya lo copié
          </Boton>
        }
      >
        <div className="campos">
          <p>
            Envíale este código. Lo escribe en su panel, en Configuración, Mi marca. No lo
            volveremos a mostrar.
          </p>
          <ParaCopiar nombre="Código de invitación" texto={creada.codigo} />
          <p>{`Vence el ${fechaCorta(creada.vence_en)}.`}</p>
        </div>
      </PanelLateral>
    );
  }
  return (
    <PanelDeEnvio
      titulo="Invitar a una franquicia"
      guardar="Crear código"
      enviando={enviando}
      problema={problema}
      conCambios={Object.values(borrador).some((valor) => valor !== '')}
      alEnviar={() => {
        void invitar();
      }}
      alCerrar={alCerrar}
    >
      {CAMPOS_DE_INVITACION.map((campo) => (
        <Campo
          key={campo.clave}
          campo={campo}
          valor={borrador[campo.clave] ?? ''}
          error={errores[campo.clave] ?? problema?.campos[campo.clave]}
          alCambiar={(valor) => {
            setBorrador((antes) => ({ ...antes, [campo.clave]: valor }));
            setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
          }}
        />
      ))}
    </PanelDeEnvio>
  );
}

function Invitaciones() {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [creando, setCreando] = useState(false);
  const [porAnular, setPorAnular] = useState<Invitacion | null>(null);
  const [version, setVersion] = useState(0);
  const anular = async (invitacion: Invitacion) => {
    setPorAnular(null);
    const hecho = await enviar(
      'crear',
      `${RUTAS.franquicias.ruta}/invitaciones/${String(invitacion.id)}/anulacion`,
      undefined,
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) return;
    avisar('bien', 'El código ya no sirve.');
    setVersion(version + 1);
  };
  return (
    <>
      <TablaPorCursor<Invitacion>
        nombre="invitaciones pendientes"
        ruta="franquicias"
        subruta="invitaciones"
        parametros={{}}
        version={version}
        icono={MailPlus}
        vacia="No hay invitaciones pendientes"
        claveDe={({ id }) => String(id)}
        sinDetalle="Esta fila ya muestra todo su detalle"
        accionesDe={(invitacion) => [
          {
            tipo: 'archivar',
            nombre: 'Anular',
            motivo: enviando ? 'Guardando' : null,
            alUsar: () => {
              setPorAnular(invitacion);
            },
          },
        ]}
        columnas={[
          { id: 'nombre', titulo: 'Franquicia', valor: ({ nombre }) => nombre },
          { id: 'ruc', titulo: 'RUC', valor: ({ ruc }) => ruc },
          {
            id: 'regalia',
            titulo: 'Regalía',
            numerica: true,
            valor: ({ regalia_bp }) => porcentaje(regalia_bp),
          },
          {
            id: 'marketing',
            titulo: 'Marketing',
            numerica: true,
            valor: ({ marketing_bp }) => porcentaje(marketing_bp),
          },
          { id: 'vence', titulo: 'Vence', valor: ({ vence_en }) => fechaCorta(vence_en) },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Invitar
          </Boton>
        }
      />
      {creando && (
        <Invitar
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
      {porAnular !== null && (
        <Confirmacion
          titulo={`Anular la invitación a ${porAnular.nombre}`}
          aceptar="Anular invitación"
          peligro
          alCancelar={() => {
            setPorAnular(null);
          }}
          alAceptar={() => {
            void anular(porAnular);
          }}
        >
          <p>Su código dejará de servir. Puedes invitarla otra vez.</p>
        </Confirmacion>
      )}
    </>
  );
}

const importe = (
  id: string,
  titulo: string,
  medida: 'venta_neta_cent' | 'ticket_cent' | 'regalia_cent' | 'marketing_cent' | 'total_cent',
) => ({
  id,
  titulo,
  numerica: true,
  valor: (una: FranquiciaComparada) => una[medida],
  celda: (una: FranquiciaComparada) => {
    const valor = una[medida];
    return valor === null ? '–' : soles(valor);
  },
});

const Unidas = () => (
  <TablaPorCursor<Franquicia>
    nombre="franquicias"
    ruta="franquicias"
    parametros={{}}
    icono={Handshake}
    vacia="Tus franquicias aparecerán aquí"
    filtros={[
      {
        id: 'activas',
        nombre: 'Estado',
        opciones: [
          { valor: 'true', nombre: 'Activas' },
          { valor: 'false', nombre: 'Terminadas' },
        ],
      },
      {
        id: 'comparte',
        nombre: 'Comparte sus ventas',
        opciones: [
          { valor: 'true', nombre: 'Sí' },
          { valor: 'false', nombre: 'No' },
        ],
      },
    ]}
    claveDe={({ id }) => String(id)}
    destinoDe={({ id }) => `/red/franquicias/${String(id)}`}
    columnas={[
      {
        id: 'nombre',
        titulo: 'Franquicia',
        valor: ({ nombre }) => nombre,
        insignia: ({ terminada_en }) => (terminada_en === null ? null : 'terminada'),
      },
      { id: 'razon', titulo: 'Empresa', valor: ({ razon_social }) => razon_social },
      {
        id: 'regalia',
        titulo: 'Regalía',
        numerica: true,
        valor: ({ regalia_bp }) => porcentaje(regalia_bp),
      },
      {
        id: 'marketing',
        titulo: 'Marketing',
        numerica: true,
        valor: ({ marketing_bp }) => porcentaje(marketing_bp),
      },
      {
        id: 'comparte',
        titulo: 'Comparte sus ventas',
        valor: ({ comparte_reportes }) => (comparte_reportes ? 'Sí' : 'No'),
      },
    ]}
  />
);

export const TablaDeRegalias = ({
  franquicia,
  version = 0,
}: {
  franquicia?: number;
  version?: number;
}) => (
  <TablaPorCursor<Regalia>
    nombre="regalías preparadas"
    ruta="regalias"
    parametros={franquicia === undefined ? {} : { franquicia_id: franquicia }}
    version={version}
    icono={FileSpreadsheet}
    vacia="Las regalías que prepares aparecerán aquí"
    filtros={[
      {
        id: 'estado',
        nombre: 'Estado',
        opciones: [
          { valor: 'por_facturar', nombre: 'Por facturar' },
          { valor: 'facturada', nombre: 'Facturadas' },
          { valor: 'anulada', nombre: 'Anuladas' },
        ],
      },
    ]}
    claveDe={({ id }) => String(id)}
    destinoDe={({ id }) => `/red/regalias/${String(id)}`}
    columnas={[
      {
        id: 'periodo',
        titulo: 'Periodo',
        valor: ({ desde, hasta }) => `${fechaCorta(desde)} al ${fechaCorta(hasta)}`,
        insignia: ({ anulada_en }) => (anulada_en === null ? null : 'anulada'),
      },
      ...(franquicia === undefined
        ? [{ id: 'franquicia', titulo: 'Franquicia', valor: (una: Regalia) => una.franquicia }]
        : []),
      {
        id: 'venta',
        titulo: 'Venta neta',
        numerica: true,
        valor: ({ venta_neta_cent }) => soles(venta_neta_cent),
      },
      {
        id: 'total',
        titulo: 'Por facturar',
        numerica: true,
        valor: ({ total_cent }) => soles(total_cent),
      },
      {
        id: 'factura',
        titulo: 'Factura',
        valor: ({ facturada }) => (facturada ? 'Emitida' : 'Sin emitir'),
      },
    ]}
  />
);

export const Franquicias = ({ ventas }: { ventas: Consulta<ReporteDeFranquicias | null> }) => (
  <Segmentos
    nombre="Franquicias"
    parametro="de"
    segmentos={[
      { id: 'unidas', nombre: 'Franquicias', contenido: <Unidas /> },
      {
        id: 'ventas',
        nombre: 'Ventas',
        contenido: (
          <TablaCompleta<FranquiciaComparada>
            nombre="ventas de las franquicias"
            consulta={ventas}
            filasDe={ventas.tipo === 'lista' ? (ventas.datos?.datos ?? []) : []}
            icono={Store}
            vacia="Las ventas que compartan aparecerán aquí"
            claveDe={({ franquicia_id }) => String(franquicia_id)}
            destinoDe={({ franquicia_id }) => `/red/franquicias/${String(franquicia_id)}`}
            columnas={[
              {
                id: 'nombre',
                titulo: 'Franquicia',
                valor: ({ nombre }) => nombre,
                insignia: ({ comparte_reportes }) =>
                  comparte_reportes ? null : 'no comparte sus ventas',
              },
              importe('venta', 'Venta neta', 'venta_neta_cent'),
              importe('ticket', 'Ticket', 'ticket_cent'),
              importe('regalia', 'Regalía', 'regalia_cent'),
              importe('marketing', 'Marketing', 'marketing_cent'),
              importe('total', 'Total', 'total_cent'),
            ]}
          />
        ),
      },
      { id: 'regalias', nombre: 'Regalías', contenido: <TablaDeRegalias /> },
      { id: 'invitaciones', nombre: 'Invitaciones', contenido: <Invitaciones /> },
    ]}
  />
);

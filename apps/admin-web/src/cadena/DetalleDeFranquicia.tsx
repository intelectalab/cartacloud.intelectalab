import { Calculator, FileSpreadsheet, Pencil, Plus, Tag, Unplug } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { hoyEnLima, nombreDelMes, sumarMeses } from '../util/fechas';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { CAMPOS_DE_FRANQUICIA, TablaDeRegalias } from './Franquicias';
import type { CalculoDeRegalia, Excepcion, Franquicia } from './tipos';

const MESES_A_ELEGIR = 24;

function mesesCerrados(desde: string): string[] {
  const actual = hoyEnLima().slice(0, 7);
  return Array.from({ length: MESES_A_ELEGIR }, (_, i) => sumarMeses(actual, -i - 1)).filter(
    (mes) => mes >= desde.slice(0, 7),
  );
}

function Regalias({ franquicia }: { franquicia: Franquicia }) {
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const meses = mesesCerrados(franquicia.desde);
  const [mes, setMes] = useState(meses[0] ?? null);
  const [confirmar, setConfirmar] = useState(false);
  const [version, setVersion] = useState(0);
  const ruta = `${RUTAS.franquicias.ruta}/${String(franquicia.id)}`;
  const calcula = mes !== null && franquicia.comparte_reportes && franquicia.terminada_en === null;
  const calculo = usePeticion(
    'franquicias',
    JSON.stringify([ruta, mes, calcula]),
    (cliente, senal) =>
      calcula
        ? cliente.leer<CalculoDeRegalia>(`${ruta}/calculo`, { mes }, senal)
        : Promise.resolve(null),
  );
  const datos = calculo.tipo === 'lista' ? calculo.datos : null;
  const preparar = async () => {
    setConfirmar(false);
    if (datos === null) return;
    const hecho = await enviar(
      'crear',
      `${ruta}/regalias`,
      { mes, venta_neta_cent: datos.venta_neta_cent },
      ({ codigo }) => {
        if (codigo === 'ventas_cambiaron' && calculo.tipo === 'lista') calculo.recargar();
      },
    );
    if (hecho === null) return;
    avisar('bien', 'La regalía quedó preparada. Su factura todavía no se emite.');
    setVersion(version + 1);
  };
  const motivo =
    franquicia.terminada_en !== null
      ? 'La relación con esta empresa terminó.'
      : !franquicia.comparte_reportes
        ? 'Esta franquicia no comparte sus ventas. Pídele que lo active en Configuración, Mi marca.'
        : mes === null
          ? 'Todavía no termina su primer mes.'
          : null;
  return (
    <Tarjeta
      titulo="Regalías"
      explica="Se calculan por mes terminado sobre la venta neta: sin IGV, recargo, propina ni envío."
      accion={
        motivo === null && (
          <>
            <ListaDesplegable
              nombre="Mes"
              valor={mes}
              opciones={meses.map((uno) => ({ valor: uno, nombre: nombreDelMes(uno) }))}
              alElegir={setMes}
            />
            <Boton
              icono={Calculator}
              variante="principal"
              motivo={
                enviando ? 'Guardando' : datos === null ? 'Espera a que termine el cálculo' : null
              }
              onClick={() => {
                setConfirmar(true);
              }}
            >
              Preparar
            </Boton>
          </>
        )
      }
    >
      <AvisoDeProblema problema={problema} />
      {motivo !== null ? (
        <Vacio icono={FileSpreadsheet} titulo="No hay nada que calcular">
          {motivo}
        </Vacio>
      ) : (
        <SegunConsulta consulta={calculo} espera="El cálculo aparecerá aquí">
          {(calculado) =>
            calculado !== null && (
              <dl className="datos resumen-de-cadena">
                {[
                  ['Días', `${fechaCorta(calculado.desde)} al ${fechaCorta(calculado.hasta)}`],
                  ['Venta neta', soles(calculado.venta_neta_cent)],
                  [`Regalía, ${porcentaje(calculado.regalia_bp)}`, soles(calculado.regalia_cent)],
                  [
                    `Marketing, ${porcentaje(calculado.marketing_bp)}`,
                    soles(calculado.marketing_cent),
                  ],
                  ['Total sin IGV', soles(calculado.total_cent)],
                ].map(([nombre, valor]) => (
                  <div key={nombre}>
                    <dt>{nombre}</dt>
                    <dd>{valor}</dd>
                  </div>
                ))}
              </dl>
            )
          }
        </SegunConsulta>
      )}
      <TablaDeRegalias franquicia={franquicia.id} version={version} />
      {confirmar && datos !== null && mes !== null && (
        <Confirmacion
          titulo={`Preparar la regalía de ${nombreDelMes(mes).toLowerCase()}`}
          aceptar="Preparar"
          alCancelar={() => {
            setConfirmar(false);
          }}
          alAceptar={() => {
            void preparar();
          }}
        >
          <p>{`Quedará por facturar ${soles(datos.total_cent)} más IGV. No se emite ninguna factura.`}</p>
        </Confirmacion>
      )}
    </Tarjeta>
  );
}

function Excepciones({ franquicia }: { franquicia: Franquicia }) {
  const avisar = useAvisar();
  const [creando, setCreando] = useState(false);
  const [porRetirar, setPorRetirar] = useState<Excepcion | null>(null);
  const [version, setVersion] = useState(0);
  const activa = franquicia.terminada_en === null;
  return (
    <Tarjeta
      titulo="Excepciones de la carta"
      explica="Platos que esta franquicia vende a otro precio o no ofrece. Rigen cuando adopte la próxima carta."
    >
      <TablaPorCursor<Excepcion>
        nombre="excepciones de la carta"
        ruta="franquicias"
        subruta={`${String(franquicia.id)}/excepciones`}
        parametros={{}}
        version={version}
        icono={Tag}
        vacia="Usa la carta de la marca sin cambios"
        filtros={[
          {
            id: 'tipo',
            nombre: 'Tipo',
            opciones: [
              { valor: 'precio', nombre: 'Otro precio' },
              { valor: 'no_se_ofrece', nombre: 'No se ofrece' },
            ],
          },
        ]}
        claveDe={({ id }) => String(id)}
        destinoDe={({ producto_id }) => `/carta/platos/${String(producto_id)}`}
        accionesDe={(excepcion) => [
          {
            tipo: 'archivar',
            nombre: 'Retirar',
            alUsar: () => {
              setPorRetirar(excepcion);
            },
          },
        ]}
        columnas={[
          { id: 'producto', titulo: 'Plato', valor: ({ producto }) => producto },
          {
            id: 'tipo',
            titulo: 'Excepción',
            valor: ({ tipo }) => (tipo === 'precio' ? 'Otro precio' : 'No lo ofrece'),
          },
          {
            id: 'precio',
            titulo: 'Precio',
            numerica: true,
            valor: ({ precio_cent }) => (precio_cent === null ? null : soles(precio_cent)),
          },
          {
            id: 'desde',
            titulo: 'Autorizada',
            valor: ({ autorizada_en }) => fechaCorta(autorizada_en),
          },
        ]}
        accionPrincipal={
          activa && (
            <Boton
              icono={Plus}
              variante="principal"
              onClick={() => {
                setCreando(true);
              }}
            >
              Autorizar excepción
            </Boton>
          )
        }
      />
      {creando && (
        <FormularioCorto
          titulo="Autorizar una excepción"
          guardar="Autorizar"
          ruta={`${RUTAS.franquicias.ruta}/${String(franquicia.id)}/excepciones`}
          hecho="La excepción quedó autorizada."
          campos={(borrador) => [
            {
              clave: 'producto_id',
              etiqueta: 'Plato',
              tipo: 'relacion',
              recurso: 'productos',
              obligatorio: true,
            },
            {
              clave: 'tipo',
              etiqueta: 'Qué se autoriza',
              tipo: 'lista',
              obligatorio: true,
              opciones: [
                { valor: 'precio', nombre: 'Venderlo a otro precio' },
                { valor: 'no_se_ofrece', nombre: 'No ofrecerlo' },
              ],
            },
            ...(borrador['tipo'] === 'precio'
              ? [
                  {
                    clave: 'precio_cent',
                    etiqueta: 'Precio con IGV',
                    tipo: 'decimal',
                    decimales: 2,
                    maximo: 100_000_000,
                    unidad: 'S/',
                    obligatorio: true,
                  } as const,
                ]
              : []),
          ]}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
      {porRetirar !== null && (
        <ConfirmarConMotivo
          titulo={`Retirar la excepción de ${porRetirar.producto}`}
          aceptar="Retirar"
          ruta={`${RUTAS.excepcionesDeCarta.ruta}/${String(porRetirar.id)}/retiro`}
          alCerrar={() => {
            setPorRetirar(null);
          }}
          alTerminar={() => {
            avisar('bien', 'La excepción quedó retirada.');
            setPorRetirar(null);
            setVersion(version + 1);
          }}
        >
          Volverá al precio de la marca cuando adopte la próxima carta.
        </ConfirmarConMotivo>
      )}
    </Tarjeta>
  );
}

export function DetalleDeFranquicia() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Franquicia>('franquicias', {}, id);
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<'editar' | 'terminar' | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const ruta = `${RUTAS.franquicias.ruta}/${id}`;
  return (
    <SegunConsulta consulta={consulta} espera="La franquicia aparecerá aquí">
      {(franquicia) => (
        <>
          <Detalle
            titulo={franquicia.nombre}
            estado={franquicia.terminada_en === null ? undefined : 'terminada'}
            datos={[
              { nombre: 'Empresa', valor: franquicia.razon_social },
              { nombre: 'RUC', valor: franquicia.ruc },
              { nombre: 'Regalía', valor: porcentaje(franquicia.regalia_bp) },
              { nombre: 'Marketing', valor: porcentaje(franquicia.marketing_bp) },
              { nombre: 'Regalías desde', valor: fechaCorta(franquicia.desde) },
              {
                nombre: 'Comparte sus ventas',
                valor: franquicia.comparte_reportes ? 'Sí' : 'No',
              },
              ...(franquicia.terminada_en === null
                ? []
                : [
                    { nombre: 'Terminó', valor: fechaCorta(franquicia.terminada_en) },
                    { nombre: 'Motivo', valor: franquicia.terminada_motivo ?? 'Sin dato' },
                  ]),
            ]}
            acciones={
              franquicia.terminada_en === null && (
                <>
                  <Boton
                    icono={Unplug}
                    onClick={() => {
                      setAbierto('terminar');
                    }}
                  >
                    Terminar relación
                  </Boton>
                  <Boton
                    icono={Pencil}
                    onClick={() => {
                      setAbierto('editar');
                    }}
                  >
                    Editar
                  </Boton>
                </>
              )
            }
          />
          <Regalias franquicia={franquicia} />
          <Excepciones franquicia={franquicia} />
          {abierto === 'editar' && (
            <FormularioCorto
              titulo="Editar franquicia"
              campos={CAMPOS_DE_FRANQUICIA}
              inicial={{ ...franquicia }}
              metodo="modificar"
              ruta={ruta}
              hecho="Los cambios se guardaron."
              alCerrar={cerrar}
              alTerminar={terminar}
            >
              <p>Los porcentajes nuevos no cambian las regalías que ya preparaste.</p>
            </FormularioCorto>
          )}
          {abierto === 'terminar' && (
            <ConfirmarConMotivo
              titulo={`Terminar la relación con ${franquicia.nombre}`}
              aceptar="Terminar relación"
              ruta={`${ruta}/baja`}
              alCerrar={cerrar}
              alTerminar={() => {
                avisar('bien', 'La relación terminó.');
                terminar();
              }}
            >
              Dejarás de ver sus ventas y ya no recibirá tu carta. Prepara antes las regalías que
              falten. Para volver, tendrás que invitarla otra vez.
            </ConfirmarConMotivo>
          )}
        </>
      )}
    </SegunConsulta>
  );
}

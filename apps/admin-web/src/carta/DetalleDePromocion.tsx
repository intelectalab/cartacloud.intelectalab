import { Archive, Pencil, Plus, RotateCcw, Ticket } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useSesion } from '../estructura/sesion';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { useReactivar } from '../recursos/acciones';
import { ArchivarRecurso } from '../recursos/ArchivarRecurso';
import { useNombres } from '../recursos/useTodo';
import { FormularioDePromocion } from './FormularioDePromocion';
import {
  condicionesDe,
  cuandoRige,
  ESTADOS,
  queDa,
  RECURSO_DE_PROMOCION,
  type Promocion,
} from './reglaDePromocion';

interface Cupon {
  id: number;
  codigo: string;
  usos_maximos: number | null;
  usos: number;
  activo: boolean;
}

const camposDeCupon = (borrador: Borrador): readonly DefinicionDeCampo[] => [
  {
    clave: 'como',
    etiqueta: 'Cómo crearlos',
    tipo: 'lista',
    opciones: [
      { valor: 'azar', nombre: 'Varios códigos al azar' },
      { valor: 'propio', nombre: 'Un código que yo elijo' },
    ],
    inicial: 'azar',
    obligatorio: true,
  },
  borrador['como'] === 'propio'
    ? {
        clave: 'codigo',
        etiqueta: 'Código',
        tipo: 'texto',
        maximo: 20,
        obligatorio: true,
        mitad: true,
        patron: {
          regla: /^[A-Za-z0-9-]{3,20}$/,
          mensaje: 'Usa de 3 a 20 letras, números o guiones.',
        },
      }
    : {
        clave: 'cantidad',
        etiqueta: 'Cuántos',
        tipo: 'entero',
        minimo: 1,
        maximo: 200,
        inicial: '1',
        obligatorio: true,
        mitad: true,
      },
  {
    clave: 'usos_maximos',
    etiqueta: 'Usos de cada uno',
    tipo: 'entero',
    minimo: 1,
    maximo: 1000000,
    mitad: true,
    ayuda: 'Vacío es sin límite.',
  },
];

function Cupones({ promocion }: { promocion: Promocion }) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [creando, setCreando] = useState(false);
  const [archivando, setArchivando] = useState<Cupon | null>(null);
  const [version, setVersion] = useState(0);
  const { ruta } = RUTAS.cupones;
  const terminar = (aviso: string) => {
    setArchivando(null);
    avisar('bien', aviso);
    setVersion(version + 1);
  };
  const reactivar = async ({ id, codigo }: Cupon) => {
    const hecho = await enviar('crear', `${ruta}/${String(id)}/alta`, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho !== null) terminar(`${codigo} está de vuelta.`);
  };
  return (
    <Tarjeta titulo="Cupones" explica="El descuento se aplica al escribir el código en la caja.">
      <TablaPorCursor<Cupon>
        nombre="cupones"
        ruta="promociones"
        subruta={`${String(promocion.id)}/cupones`}
        parametros={{}}
        version={version}
        icono={Ticket}
        vacia="Tus cupones aparecerán aquí"
        claveDe={({ id }) => String(id)}
        columnas={[
          {
            id: 'codigo',
            titulo: 'Código',
            valor: ({ codigo }) => codigo,
            insignia: ({ activo }) => (activo ? null : 'archivado'),
          },
          { id: 'usos', titulo: 'Usos', numerica: true, valor: ({ usos }) => usos },
          {
            id: 'maximo',
            titulo: 'Límite',
            numerica: true,
            valor: ({ usos_maximos }) => usos_maximos ?? 'Sin límite',
          },
        ]}
        accionesDe={(cupon) => [
          cupon.activo
            ? {
                tipo: 'archivar',
                motivo: null,
                alUsar: () => {
                  setArchivando(cupon);
                },
              }
            : {
                tipo: 'reactivar',
                motivo: enviando ? 'Reactivando' : null,
                alUsar: () => {
                  void reactivar(cupon);
                },
              },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            motivo={promocion.activa ? null : 'Primero reactiva la promoción'}
            onClick={() => {
              setCreando(true);
            }}
          >
            Crear cupones
          </Boton>
        }
      />
      {creando && (
        <FormularioCorto
          titulo="Crear cupones"
          campos={camposDeCupon}
          inicial={{ como: 'azar', cantidad: '1' }}
          ruta={`${RUTAS.promociones.ruta}/${String(promocion.id)}/cupones`}
          hecho="Los cupones quedaron creados."
          guardar="Crear"
          sinCambios
          cuerpoDe={({ como: _como, ...datos }) => datos}
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
      {archivando !== null && (
        <ConfirmarConMotivo
          titulo={`Archivar ${archivando.codigo}`}
          aceptar="Archivar"
          ruta={`${ruta}/${String(archivando.id)}/baja`}
          alCerrar={() => {
            setArchivando(null);
          }}
          alTerminar={() => {
            terminar(`${archivando.codigo} quedó archivado.`);
          }}
        >
          Dejará de aceptarse en la caja. Las ventas que lo usaron no cambian.
        </ConfirmarConMotivo>
      )}
    </Tarjeta>
  );
}

function Ficha({ promocion, recargar }: { promocion: Promocion; recargar: () => void }) {
  const { locales } = useSesion();
  const platos = useNombres('productos');
  const categorias = useNombres('categorias');
  const [abierto, setAbierto] = useState<'editar' | 'archivar' | null>(null);
  const { enviando, reactivar } = useReactivar(RECURSO_DE_PROMOCION, recargar);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  return (
    <>
      <Detalle
        titulo={promocion.nombre}
        estado={ESTADOS[promocion.estado].toLowerCase()}
        datos={[
          { nombre: 'Qué da', valor: queDa(promocion) },
          { nombre: 'Cuándo', valor: cuandoRige(promocion) },
          { nombre: 'Usos', valor: String(promocion.usos) },
          ...condicionesDe(promocion, { platos, categorias, locales }),
        ]}
        acciones={
          <>
            <Boton
              icono={Pencil}
              motivo={promocion.activa ? null : 'Ya está archivada'}
              onClick={() => {
                setAbierto('editar');
              }}
            >
              Editar
            </Boton>
            {promocion.activa ? (
              <Boton
                icono={Archive}
                onClick={() => {
                  setAbierto('archivar');
                }}
              >
                Archivar
              </Boton>
            ) : (
              <Boton
                icono={RotateCcw}
                motivo={enviando ? 'Reactivando' : null}
                onClick={() => {
                  void reactivar(promocion);
                }}
              >
                Reactivar
              </Boton>
            )}
          </>
        }
      />
      {promocion.requiere_cupon && <Cupones promocion={promocion} />}
      {abierto === 'editar' && (
        <FormularioDePromocion promocion={promocion} alCerrar={cerrar} alTerminar={terminar} />
      )}
      {abierto === 'archivar' && (
        <ArchivarRecurso
          recurso={RECURSO_DE_PROMOCION}
          fila={promocion}
          alCerrar={cerrar}
          alArchivar={terminar}
        />
      )}
    </>
  );
}

export function DetalleDePromocion() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Promocion>('promociones', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(promocion) => (
        <Ficha
          key={promocion.id}
          promocion={promocion}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

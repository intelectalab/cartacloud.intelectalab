import { Fingerprint, Plus } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { aBorrador, type DefinicionDeCampo, type Registro } from '../formulario/campos';
import { fechaCorta } from '../util/formato';
import { FormularioLateral } from './FormularioLateral';
import type { Marca } from './tipos';
import { comoOpciones, useEquipo } from './useEquipo';

const TIPOS = { entrada: 'Entrada', salida: 'Salida' } as const;

const CUANDO: readonly DefinicionDeCampo[] = [
  { clave: 'dia', etiqueta: 'Día', tipo: 'fecha', obligatorio: true },
  {
    clave: 'hora',
    etiqueta: 'Hora',
    tipo: 'texto',
    maximo: 5,
    obligatorio: true,
    ayuda: 'De 00:00 a 23:59, como 18:05.',
    patron: { regla: /^([01]\d|2[0-3]):[0-5]\d$/, mensaje: 'Escribe la hora como 18:05.' },
  },
  { clave: 'motivo', etiqueta: 'Motivo', tipo: 'texto', maximo: 200, obligatorio: true },
];

const TIPO: DefinicionDeCampo = {
  clave: 'tipo',
  etiqueta: 'Marca',
  tipo: 'lista',
  obligatorio: true,
  opciones: Object.entries(TIPOS).map(([valor, nombre]) => ({ valor, nombre })),
};

const conMomento = ({ dia, hora, ...resto }: Registro) => ({
  ...resto,
  ocurrido_en: `${String(dia)}T${String(hora)}:00-05:00`,
});

function borradorDe({ ocurrido_en }: Marca) {
  const { cuando } = aBorrador([{ clave: 'cuando', etiqueta: '', tipo: 'fecha_hora' }], {
    cuando: ocurrido_en,
  });
  const [dia = '', hora = ''] = String(cuando).split('T');
  return { dia, hora };
}

export function Marcas({ alCambiar }: { alCambiar: () => void }) {
  const { local, desde, hasta } = useFiltros();
  const [version, setVersion] = useState(0);
  const [abierto, setAbierto] = useState<Marca | 'nueva' | null>(null);
  const [porAnular, setPorAnular] = useState<Marca | null>(null);
  const equipo = useEquipo(local);
  const cerrar = () => {
    setAbierto(null);
    setPorAnular(null);
  };
  const terminar = () => {
    cerrar();
    setVersion((antes) => antes + 1);
    alCambiar();
  };

  return (
    <>
      <TablaPorCursor<Marca>
        nombre="marcas"
        ruta="marcaciones"
        parametros={{ local_id: local, desde, hasta }}
        version={version}
        icono={Fingerprint}
        vacia="Las entradas y salidas aparecerán aquí"
        sinBusqueda="Usa el filtro por estado"
        sinDetalle="Todos sus datos ya están aquí"
        claveDe={({ id }) => id}
        filtros={[
          {
            id: 'estado',
            nombre: 'Estado',
            opciones: [{ valor: 'sin_pareja', nombre: 'Por corregir' }],
          },
        ]}
        columnas={[
          {
            id: 'persona',
            titulo: 'Persona',
            valor: ({ persona }) => persona,
            insignia: ({ sin_pareja, tipo }) =>
              sin_pareja ? (tipo === 'entrada' ? 'Falta la salida' : 'Falta la entrada') : null,
          },
          { id: 'tipo', titulo: 'Marca', valor: ({ tipo }) => TIPOS[tipo] },
          {
            id: 'momento',
            titulo: 'Hora',
            valor: ({ ocurrido_en }) => ocurrido_en,
            celda: ({ ocurrido_en }) => fechaCorta(ocurrido_en),
          },
          { id: 'local', titulo: 'Local', valor: (marca) => marca.local },
          {
            id: 'origen',
            titulo: 'Registrada por',
            valor: ({ corrigio, motivo }) =>
              corrigio === null ? 'La misma persona' : `${corrigio}: ${motivo ?? ''}`,
          },
        ]}
        accionesDe={(marca) => [
          {
            tipo: 'editar',
            nombre: 'Corregir la hora',
            alUsar: () => {
              setAbierto(marca);
            },
          },
          {
            tipo: 'archivar',
            nombre: 'Anular la marca',
            alUsar: () => {
              setPorAnular(marca);
            },
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            motivo={
              local === null
                ? 'Elige un local arriba'
                : equipo.tipo === 'lista'
                  ? null
                  : 'Espera un momento'
            }
            onClick={() => {
              setAbierto('nueva');
            }}
          >
            Agregar marca
          </Boton>
        }
      />
      {abierto === 'nueva' && equipo.tipo === 'lista' && (
        <FormularioLateral
          titulo="Agregar marca"
          campos={[
            {
              clave: 'usuario_id',
              etiqueta: 'Persona',
              tipo: 'lista',
              numerica: true,
              obligatorio: true,
              opciones: comoOpciones(equipo.datos),
            },
            TIPO,
            ...CUANDO,
          ]}
          inicial={{ dia: hasta }}
          aviso="La marca quedó registrada."
          envioDe={(valores) => ({
            metodo: 'crear',
            ruta: RUTAS.marcaciones.ruta,
            cuerpo: { ...conMomento(valores), local_id: Number(local) },
          })}
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto !== null && abierto !== 'nueva' && (
        <FormularioLateral
          titulo={`${TIPOS[abierto.tipo]} de ${abierto.persona}`}
          campos={CUANDO}
          inicial={borradorDe(abierto)}
          aviso="La hora quedó corregida."
          envioDe={(valores) => ({
            metodo: 'crear',
            ruta: `${RUTAS.marcaciones.ruta}/${abierto.id}/correccion`,
            cuerpo: conMomento(valores),
          })}
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {porAnular && (
        <ConfirmarConMotivo
          titulo="Anular marca"
          aceptar="Anular marca"
          ruta={`${RUTAS.marcaciones.ruta}/${porAnular.id}/anulacion`}
          alCerrar={cerrar}
          alTerminar={terminar}
        >
          Dejará de contar en las horas de {porAnular.persona}. Quedará en el historial.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

import { useId, useState, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { Campo } from '../formulario/Campo';
import { desdeBorrador, type DefinicionDeCampo, type Errores } from '../formulario/campos';
import { Relacion } from '../recursos/Relacion';

const PLATO = {
  clave: 'producto_id',
  etiqueta: 'Plato',
  tipo: 'relacion',
  recurso: 'productos',
  obligatorio: true,
} as const satisfies DefinicionDeCampo;
const LISTA = {
  clave: 'lista_precio_id',
  etiqueta: 'Lista de precios',
  tipo: 'relacion',
  recurso: 'listasDePrecio',
  obligatorio: true,
} as const satisfies DefinicionDeCampo;
const PRECIO: DefinicionDeCampo = {
  clave: 'precio_cent',
  etiqueta: 'Precio',
  tipo: 'decimal',
  decimales: 2,
  maximo: 100000000,
  unidad: 'soles',
  obligatorio: true,
  ayuda: 'Es lo que paga el cliente, con impuestos incluidos.',
};
const EMPIEZA: DefinicionDeCampo = {
  clave: 'empieza',
  etiqueta: 'Empieza',
  tipo: 'lista',
  obligatorio: true,
  opciones: [
    { valor: 'ahora', nombre: 'Ahora mismo' },
    { valor: 'despues', nombre: 'En otra fecha' },
  ],
};
const DESDE: DefinicionDeCampo = {
  clave: 'vigente_desde',
  etiqueta: 'Desde cuándo',
  tipo: 'fecha_hora',
  obligatorio: true,
};

export function NuevoPrecio({
  plato,
  lista,
  alCerrar,
  alTerminar,
}: {
  plato?: string;
  lista?: string;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const [borrador, setBorrador] = useState<Record<string, string>>({
    producto_id: plato ?? '',
    lista_precio_id: lista ?? '',
    precio_cent: '',
    empieza: 'ahora',
  });
  const [errores, setErrores] = useState<Errores>({});
  const campos = [
    ...(plato === undefined ? [PLATO] : []),
    ...(lista === undefined ? [LISTA] : []),
    PRECIO,
    EMPIEZA,
    ...(borrador['empieza'] === 'despues' ? [DESDE] : []),
  ];
  const motivo = enviando
    ? 'Guardando'
    : borrador['precio_cent'] === ''
      ? 'Escribe el precio'
      : null;

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const { valores, errores: hallados } = desdeBorrador(campos, borrador);
    setErrores(hallados);
    if (Object.keys(hallados).length > 0) return;
    const ruta = `${RUTAS.listasDePrecio.ruta}/${borrador['lista_precio_id'] ?? ''}/precios`;
    const hecho = await enviar('crear', ruta, {
      producto_id: Number(borrador['producto_id']),
      precio_cent: valores['precio_cent'],
      ...(valores['vigente_desde'] === undefined
        ? {}
        : { vigente_desde: valores['vigente_desde'] }),
    });
    if (hecho === null) return;
    avisar(
      'bien',
      borrador['empieza'] === 'ahora' ? 'El precio nuevo ya rige.' : 'El precio quedó programado.',
    );
    alTerminar();
  };

  return (
    <PanelLateral
      titulo="Nuevo precio"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
            }}
          >
            Guardar
          </Boton>
        </>
      }
    >
      <form
        id={id}
        className="campos"
        noValidate
        onSubmit={(evento) => {
          void guardar(evento);
        }}
      >
        <AvisoDeProblema problema={problema} />
        {campos.map((campo) => {
          const valor = borrador[campo.clave] ?? '';
          const error = errores[campo.clave] ?? problema?.campos[campo.clave];
          const alCambiar = (nuevo: string | boolean) => {
            setBorrador((antes) => ({ ...antes, [campo.clave]: String(nuevo) }));
            setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
          };
          return (
            <Campo
              key={campo.clave}
              campo={campo}
              valor={valor}
              error={error}
              alCambiar={alCambiar}
              relacion={
                campo.tipo === 'relacion' && (
                  <Relacion
                    recurso={campo.recurso}
                    nombre={campo.etiqueta}
                    valor={valor}
                    invalida={error !== undefined}
                    version={0}
                    alElegir={alCambiar}
                  />
                )
              }
            />
          );
        })}
      </form>
    </PanelLateral>
  );
}

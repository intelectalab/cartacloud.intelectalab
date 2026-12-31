import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import { Segmentos } from '../componentes/Segmentos';
import type { CausaDeAnulacion, Cuenta, Linea } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { anularEnviado } from '../operaciones/cocina';
import { Autorizar } from './Autorizar';

const CAUSAS: { valor: CausaDeAnulacion; nombre: string }[] = [
  { valor: 'error_comanda', nombre: 'Se pidió mal' },
  { valor: 'cliente_cambio', nombre: 'El cliente cambió de idea' },
  { valor: 'demora', nombre: 'Demoró mucho' },
  { valor: 'calidad', nombre: 'Problema con el plato' },
  { valor: 'otro', nombre: 'Otro motivo' },
];

export function AnularEnviado({
  cuenta,
  linea,
  alTerminar,
  alCerrar,
}: {
  cuenta: Cuenta;
  linea: Linea;
  alTerminar: (cuenta: Cuenta) => void;
  alCerrar: () => void;
}) {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const maximo = linea.cantidadMil / 1000;
  const [cantidad, setCantidad] = useState(maximo);
  const [causa, setCausa] = useState<CausaDeAnulacion | null>(null);
  const [causaTexto, setCausaTexto] = useState('');
  const [preparado, setPreparado] = useState<'si' | 'no'>('si');
  const [autorizando, setAutorizando] = useState(false);
  if (autorizando && causa !== null) {
    return (
      <Autorizar
        titulo="Autorizar la anulación"
        capacidad="item.anular_enviado"
        objetoTipo="venta_detalle"
        objetoId={linea.id}
        alAutorizar={(autorizacion) => {
          void hacer((puesto) =>
            anularEnviado(puesto, persona.id, {
              cuentaId: cuenta.id,
              lineaId: linea.id,
              cantidad,
              causa,
              causaTexto,
              yaPreparado: preparado === 'si',
              autorizacion,
            }),
          ).then((hecha) => {
            if (hecha) alTerminar(hecha);
            else setAutorizando(false);
          });
        }}
        alCerrar={() => {
          setAutorizando(false);
        }}
      />
    );
  }
  return (
    <Hoja
      titulo={`Anular ${linea.nombre}`}
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="peligro"
          grande
          ancho
          motivo={
            ocupado
              ? 'Guardando'
              : causa === null
                ? 'Elige el motivo'
                : causa === 'otro' && causaTexto.trim() === ''
                  ? 'Escribe el motivo'
                  : null
          }
          onClick={() => {
            setAutorizando(true);
          }}
        >
          Anular
        </Boton>
      }
    >
      <div className="formulario">
        {maximo > 1 && (
          <Cantidad
            nombre="porciones por anular"
            valor={cantidad}
            minimo={1}
            maximo={maximo}
            alCambiar={setCantidad}
          />
        )}
        <div className="grupo" role="group" aria-label="Motivo">
          {CAUSAS.map(({ valor, nombre }) => (
            <button
              key={valor}
              type="button"
              className="opcion"
              aria-pressed={causa === valor}
              onClick={() => {
                setCausa(valor);
              }}
            >
              <span>{nombre}</span>
            </button>
          ))}
        </div>
        {causa === 'otro' && (
          <Campo nombre="Cuál" valor={causaTexto} alCambiar={setCausaTexto} largo={200} enfocar />
        )}
        <Segmentos
          nombre="Estado del plato"
          opciones={[
            { valor: 'si', nombre: 'Ya se preparó' },
            { valor: 'no', nombre: 'No se preparó' },
          ]}
          valor={preparado}
          alElegir={setPreparado}
        />
      </div>
    </Hoja>
  );
}

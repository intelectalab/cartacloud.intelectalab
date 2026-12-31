import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Cuenta, Linea } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { ponerCortesia } from '../operaciones/cortesias';
import { Autorizar } from './Autorizar';

export function PonerCortesia({
  cuenta,
  linea,
  alCerrar,
}: {
  cuenta: Cuenta;
  linea: Linea;
  alCerrar: () => void;
}) {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const maximo = linea.cantidadMil / 1000;
  const [cantidad, setCantidad] = useState(maximo);
  const [causa, setCausa] = useState(linea.cortesia?.causa ?? '');
  const [pideAutorizacion, setPideAutorizacion] = useState(false);

  const guardar = async (motivoDado: string | null, autorizacion?: Autorizacion) => {
    const hecha = await hacer(
      (puesto) =>
        ponerCortesia(puesto, persona.id, {
          cuentaId: cuenta.id,
          lineaId: linea.id,
          cantidad,
          causa: motivoDado,
          autorizacion,
        }),
      (falla) => {
        const sobreTope = falla instanceof ErrorDelPos && falla.codigo === 'cortesia_sobre_tope';
        if (sobreTope && !autorizacion) setPideAutorizacion(true);
        return sobreTope && !autorizacion;
      },
    );
    if (hecha) alCerrar();
    else if (autorizacion) setPideAutorizacion(false);
  };

  if (pideAutorizacion) {
    return (
      <Autorizar
        titulo="La cortesía pasa tu tope"
        capacidad="cortesia.aplicar"
        objetoTipo="venta"
        objetoId={cuenta.id}
        alAutorizar={(autorizacion) => {
          void guardar(causa, autorizacion);
        }}
        alCerrar={() => {
          setPideAutorizacion(false);
        }}
      />
    );
  }
  return (
    <Hoja
      titulo={`Cortesía: ${linea.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          {linea.cortesia !== null && (
            <Boton
              grande
              motivo={ocupado ? 'Guardando' : null}
              onClick={() => {
                void guardar(null);
              }}
            >
              Volver a cobrar
            </Boton>
          )}
          <Boton
            variante="principal"
            grande
            ancho
            motivo={ocupado ? 'Guardando' : causa.trim() === '' ? 'Escribe el motivo' : null}
            onClick={() => {
              void guardar(causa);
            }}
          >
            Invitar
          </Boton>
        </>
      }
    >
      <div className="formulario">
        {maximo > 1 && linea.cortesia === null && (
          <Cantidad
            nombre="porciones de cortesía"
            valor={cantidad}
            minimo={1}
            maximo={maximo}
            alCambiar={setCantidad}
          />
        )}
        <Campo
          nombre="Motivo"
          valor={causa}
          alCambiar={setCausa}
          ejemplo="Demora en la cocina"
          largo={200}
          enfocar
        />
      </div>
    </Hoja>
  );
}

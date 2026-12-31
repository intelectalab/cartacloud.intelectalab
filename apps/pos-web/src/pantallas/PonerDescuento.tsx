import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Monto } from '../componentes/Monto';
import { Segmentos } from '../componentes/Segmentos';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Cuenta, Descuento, Linea } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { descontar } from '../operaciones/cuentas';
import { aCentimos, comoTexto } from '../util/dinero';
import { Autorizar } from './Autorizar';

const TIPOS = [
  { valor: 'porcentaje', nombre: 'Porcentaje' },
  { valor: 'monto', nombre: 'Soles' },
] as const;

export function PonerDescuento({
  cuenta,
  linea,
  alCerrar,
}: {
  cuenta: Cuenta;
  linea: Linea | null;
  alCerrar: () => void;
}) {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const actual = linea === null ? cuenta.descuento : linea.descuento;
  const [tipo, setTipo] = useState<Descuento['tipo']>(actual?.tipo ?? 'porcentaje');
  const [texto, setTexto] = useState(actual ? comoTexto(actual.valor) : '');
  const [pideAutorizacion, setPideAutorizacion] = useState(false);

  const aplicar = async (valor: number, autorizacion?: Autorizacion) => {
    const hecha = await hacer(
      (puesto) =>
        descontar(puesto, persona.id, {
          cuentaId: cuenta.id,
          lineaId: linea?.id,
          tipo,
          valor,
          autorizacion,
        }),
      (motivo) => {
        const sobreTope = motivo instanceof ErrorDelPos && motivo.codigo === 'descuento_sobre_tope';
        if (sobreTope && !autorizacion) setPideAutorizacion(true);
        return sobreTope && !autorizacion;
      },
    );
    if (hecha) alCerrar();
    else if (autorizacion) setPideAutorizacion(false);
  };
  const valor = aCentimos(texto) ?? 0;

  if (pideAutorizacion) {
    return (
      <Autorizar
        titulo="El descuento pasa tu tope"
        capacidad="descuento.sobre_tope"
        objetoTipo="venta"
        objetoId={cuenta.id}
        alAutorizar={(autorizacion) => {
          void aplicar(valor, autorizacion);
        }}
        alCerrar={() => {
          setPideAutorizacion(false);
        }}
      />
    );
  }
  return (
    <Hoja
      titulo={linea === null ? 'Descuento a la cuenta' : `Descuento a ${linea.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          {actual && (
            <Boton
              grande
              onClick={() => {
                void aplicar(0);
              }}
            >
              Quitar
            </Boton>
          )}
          <Boton
            variante="principal"
            grande
            ancho
            motivo={ocupado ? 'Guardando' : valor === 0 ? 'Escribe el descuento' : null}
            onClick={() => {
              void aplicar(valor);
            }}
          >
            Aplicar
          </Boton>
        </>
      }
    >
      <div className="formulario">
        <Segmentos
          nombre="Tipo de descuento"
          opciones={TIPOS}
          valor={tipo}
          alElegir={(nuevo) => {
            setTipo(nuevo);
            setTexto('');
          }}
        />
        <Monto
          nombre="Descuento"
          unidad={tipo === 'monto' ? 'S/' : '%'}
          texto={texto}
          alCambiar={setTexto}
        />
      </div>
    </Hoja>
  );
}

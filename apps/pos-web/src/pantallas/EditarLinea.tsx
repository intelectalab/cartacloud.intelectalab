import { Ban, Gift, Percent, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import type { Cuenta, Linea } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { cambiarCantidad, cambiarNota, quitarLinea } from '../operaciones/cuentas';
import { AnularEnviado } from './AnularEnviado';
import { PonerCortesia } from './PonerCortesia';
import { PonerDescuento } from './PonerDescuento';

export function EditarLinea({
  cuenta,
  linea,
  alCerrar,
  alVaciar,
}: {
  cuenta: Cuenta;
  linea: Linea;
  alCerrar: () => void;
  alVaciar: () => void;
}) {
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [cantidad, setCantidad] = useState(linea.cantidadMil / 1000);
  const [nota, setNota] = useState(linea.nota);
  const [ajuste, setAjuste] = useState<'descuento' | 'cortesia' | 'anular' | null>(null);
  const cual = { cuentaId: cuenta.id, lineaId: linea.id };
  if (ajuste === 'descuento') {
    return <PonerDescuento cuenta={cuenta} linea={linea} alCerrar={alCerrar} />;
  }
  if (ajuste === 'cortesia') {
    return <PonerCortesia cuenta={cuenta} linea={linea} alCerrar={alCerrar} />;
  }

  if (ajuste === 'anular') {
    return (
      <AnularEnviado
        cuenta={cuenta}
        linea={linea}
        alTerminar={({ lineas }) => {
          alCerrar();
          if (lineas.length === 0) alVaciar();
        }}
        alCerrar={() => {
          setAjuste(null);
        }}
      />
    );
  }
  const enviado = linea.tanda !== null;
  const conParte =
    linea.parteDe !== null || cuenta.lineas.some(({ parteDe }) => parteDe === linea.id);
  const fija = conParte ? 'Quita la cortesía de este plato antes de cambiarlo' : null;

  const guardar = async () => {
    const hecho = await hacer(async (puesto) => {
      if (cantidad * 1000 !== linea.cantidadMil) {
        await cambiarCantidad(puesto, persona.id, { ...cual, cantidad });
      }
      if (nota.trim() !== linea.nota) await cambiarNota(puesto, persona.id, { ...cual, nota });
      return true;
    });
    if (hecho) alCerrar();
  };
  return (
    <Hoja
      titulo={linea.nombre}
      alCerrar={alCerrar}
      pie={
        enviado || conParte ? undefined : (
          <Boton
            variante="principal"
            grande
            ancho
            motivo={ocupado ? 'Guardando' : null}
            onClick={() => {
              void guardar();
            }}
          >
            Guardar
          </Boton>
        )
      }
    >
      <div className="formulario">
        {enviado && <p className="tenue">Ya se envió a cocina, en la tanda {linea.tanda}.</p>}
        {!enviado && !conParte && (
          <Cantidad nombre="porciones" valor={cantidad} minimo={1} alCambiar={setCantidad} />
        )}
        <div className="fila">
          <Boton
            icono={Percent}
            motivo={linea.cortesia === null ? fija : 'Un plato de cortesía no lleva descuento'}
            onClick={() => {
              setAjuste('descuento');
            }}
          >
            Descuento
          </Boton>
          <Boton
            icono={Gift}
            motivo={linea.cortesia === null ? fija : null}
            onClick={() => {
              setAjuste('cortesia');
            }}
          >
            Cortesía
          </Boton>
          <Boton
            icono={enviado ? Ban : Trash2}
            variante="tenue"
            motivo={fija}
            onClick={() => {
              if (enviado) {
                setAjuste('anular');
                return;
              }
              void hacer((puesto) => quitarLinea(puesto, persona.id, cual)).then((hecha) => {
                if (!hecha) return;
                alCerrar();
                if (hecha.estado === 'sin_venta') alVaciar();
              });
            }}
          >
            {enviado ? 'Anular' : 'Quitar'}
          </Boton>
        </div>
        {!enviado && !conParte && (
          <Campo nombre="Nota para la cocina" valor={nota} alCambiar={setNota} />
        )}
      </div>
    </Hoja>
  );
}

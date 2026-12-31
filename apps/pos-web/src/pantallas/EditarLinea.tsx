import { Percent, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import type { Cuenta, Linea } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { cambiarCantidad, cambiarNota, quitarLinea } from '../operaciones/cuentas';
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
  const [descontando, setDescontando] = useState(false);
  const cual = { cuentaId: cuenta.id, lineaId: linea.id };
  if (descontando) return <PonerDescuento cuenta={cuenta} linea={linea} alCerrar={alCerrar} />;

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
      }
    >
      <div className="formulario">
        <div className="fila">
          <Cantidad nombre="porciones" valor={cantidad} minimo={1} alCambiar={setCantidad} />
          <Boton
            icono={Percent}
            onClick={() => {
              setDescontando(true);
            }}
          >
            Descuento
          </Boton>
          <Boton
            icono={Trash2}
            variante="tenue"
            onClick={() => {
              void hacer((puesto) => quitarLinea(puesto, persona.id, cual)).then((hecha) => {
                if (!hecha) return;
                alCerrar();
                if (hecha.estado === 'sin_venta') alVaciar();
              });
            }}
          >
            Quitar
          </Boton>
        </div>
        <Campo nombre="Nota para la cocina" valor={nota} alCambiar={setNota} />
      </div>
    </Hoja>
  );
}

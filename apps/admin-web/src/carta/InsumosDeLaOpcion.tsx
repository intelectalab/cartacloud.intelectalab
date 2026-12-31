import { PackageMinus, PackagePlus, Scale } from 'lucide-react';
import { useState } from 'react';
import { useParteDe } from '../api/parte';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { conSigno } from '../insumos/cantidades';
import type { Opcion } from './tipos';

interface EfectosDeOpcion {
  insumos: { insumo_id: number; delta_mil: number; nombre: string; unidad: string }[];
}

const CAMPOS: readonly DefinicionDeCampo[] = [
  {
    clave: 'insumos',
    etiqueta: 'Insumos que cambian',
    tipo: 'efectos',
    obligatorio: true,
    ayuda: 'Se suma o se quita de la receta del plato cada vez que eligen esta opción.',
  },
];

export function InsumosDeLaOpcion({ opcion }: { opcion: Opcion }) {
  const [abierto, setAbierto] = useState(false);
  return (
    <>
      <Boton
        icono={Scale}
        nombre={`Insumos de ${opcion.nombre}`}
        variante="tenue"
        onClick={() => {
          setAbierto(true);
        }}
      />
      {abierto && (
        <Insumos
          opcion={opcion}
          alCerrar={() => {
            setAbierto(false);
          }}
        />
      )}
    </>
  );
}

function Insumos({ opcion, alCerrar }: { opcion: Opcion; alCerrar: () => void }) {
  const consulta = useParteDe<EfectosDeOpcion>('opciones', opcion.id, 'insumos');
  const [editando, setEditando] = useState(false);
  if (editando && consulta.tipo === 'lista') {
    return (
      <FormularioCorto
        titulo={`Insumos de ${opcion.nombre}`}
        campos={CAMPOS}
        inicial={{ ...consulta.datos }}
        ruta={`${RUTAS.opciones.ruta}/${String(opcion.id)}/insumos`}
        hecho="Los insumos de la opción quedaron guardados."
        alCerrar={alCerrar}
        alTerminar={alCerrar}
      />
    );
  }
  return (
    <PanelLateral
      titulo={`Insumos de ${opcion.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cerrar</Boton>
          <Boton
            variante="principal"
            motivo={
              !opcion.activo
                ? 'Primero reactiva la opción'
                : consulta.tipo === 'lista'
                  ? null
                  : 'Cargando'
            }
            onClick={() => {
              setEditando(true);
            }}
          >
            Cambiar insumos
          </Boton>
        </>
      }
    >
      <SegunConsulta consulta={consulta} espera="Sus insumos aparecerán aquí">
        {({ insumos }) =>
          insumos.length === 0 ? (
            <Vacio icono={Scale} titulo="No cambia los insumos del plato" />
          ) : (
            <ul className="renglones">
              {insumos.map(({ insumo_id, delta_mil, nombre, unidad }) => (
                <li key={insumo_id}>
                  <span className="renglon-icono">
                    {delta_mil > 0 ? (
                      <PackagePlus size={19} aria-hidden />
                    ) : (
                      <PackageMinus size={19} aria-hidden />
                    )}
                  </span>
                  <span className="recortado">{nombre}</span>
                  <strong className="renglon-valor">{conSigno(delta_mil, unidad)}</strong>
                </li>
              ))}
            </ul>
          )
        }
      </SegunConsulta>
    </PanelLateral>
  );
}

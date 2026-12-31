import { HandPlatter, Pencil, Plus, Truck, Utensils, X } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { numero, soles } from '../util/formato';
import { FormularioDePlato } from './FormularioDePlato';
import { CONCEPTOS, nombreDelCargo, type Cargo, type Cotizacion, type Linea } from './tipos';

interface Propiedades {
  cotizacion: Cotizacion;
  recargar: () => void;
}

const SOLO_BORRADOR = 'Regrésala a borrador para cambiarla';
const DEL_CARGO: DefinicionDeCampo[] = [
  {
    clave: 'concepto',
    etiqueta: 'Cargo',
    tipo: 'lista',
    obligatorio: true,
    opciones: CONCEPTOS,
  },
  { clave: 'descripcion', etiqueta: 'Detalle', tipo: 'texto', maximo: 300 },
  {
    clave: 'monto_cent',
    etiqueta: 'Precio',
    tipo: 'decimal',
    decimales: 2,
    maximo: 1000000000,
    unidad: 'soles',
    obligatorio: true,
    mitad: true,
    ayuda: 'Con impuestos incluidos.',
  },
];
const COSTO: DefinicionDeCampo = {
  clave: 'costo_cent',
  etiqueta: 'Lo que te cuesta',
  tipo: 'decimal',
  decimales: 2,
  maximo: 1000000000,
  unidad: 'soles',
  inicial: '0',
  obligatorio: true,
  mitad: true,
};

function useQuitar(alTerminar: () => void) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const quitar = async (ruta: string, nombre: string) => {
    const hecho = await enviar('crear', ruta, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', `Quitaste ${nombre}.`);
    alTerminar();
  };
  return { quitar, enviando };
}

export function Platos({ cotizacion, recargar }: Propiedades) {
  const [abierto, setAbierto] = useState<Linea | 'nuevo' | null>(null);
  const { quitar, enviando } = useQuitar(recargar);
  const editable = cotizacion.estado === 'borrador';
  const cerrar = () => {
    setAbierto(null);
  };
  return (
    <Tarjeta
      titulo="Platos"
      accion={
        <Boton
          icono={Plus}
          motivo={editable ? null : SOLO_BORRADOR}
          onClick={() => {
            setAbierto('nuevo');
          }}
        >
          Agregar plato
        </Boton>
      }
    >
      {cotizacion.lineas.length === 0 ? (
        <Vacio icono={Utensils} titulo="Todavía no hay platos" />
      ) : (
        <ul className="renglones">
          {cotizacion.lineas.map((linea) => (
            <li key={linea.id}>
              <span className="renglon-icono">
                <Utensils size={19} aria-hidden />
              </span>
              <span className="recortado">
                {linea.descripcion}
                <small>
                  {numero(linea.cantidad_mil)} por {soles(linea.precio_unit_cent)}
                </small>
              </span>
              <span className="renglon-valor">{soles(linea.total_cent)}</span>
              {editable && (
                <>
                  <Boton
                    icono={Pencil}
                    nombre={`Editar ${linea.descripcion}`}
                    variante="tenue"
                    onClick={() => {
                      setAbierto(linea);
                    }}
                  />
                  <Boton
                    icono={X}
                    nombre={`Quitar ${linea.descripcion}`}
                    variante="tenue"
                    motivo={enviando ? 'Guardando' : null}
                    onClick={() => {
                      void quitar(
                        `${RUTAS.cotizaciones.ruta}/${String(cotizacion.id)}/lineas/${String(linea.id)}/retiro`,
                        linea.descripcion,
                      );
                    }}
                  />
                </>
              )}
            </li>
          ))}
        </ul>
      )}
      {abierto !== null && (
        <FormularioDePlato
          cotizacion={cotizacion}
          {...(abierto === 'nuevo' ? {} : { linea: abierto })}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

export function Cargos({ cotizacion, recargar }: Propiedades) {
  const [abierto, setAbierto] = useState<Cargo | 'nuevo' | null>(null);
  const { quitar, enviando } = useQuitar(recargar);
  const editable = cotizacion.estado === 'borrador';
  const base = `${RUTAS.cotizaciones.ruta}/${String(cotizacion.id)}/cargos`;
  const cerrar = () => {
    setAbierto(null);
  };
  return (
    <Tarjeta
      titulo="Cargos aparte"
      explica="Lo que se cobra además de la comida: mozos, alquiler o traslado."
      accion={
        <Boton
          icono={Plus}
          motivo={editable ? null : SOLO_BORRADOR}
          onClick={() => {
            setAbierto('nuevo');
          }}
        >
          Agregar cargo
        </Boton>
      }
    >
      {cotizacion.cargos.length === 0 ? (
        <Vacio icono={HandPlatter} titulo="Sin cargos aparte" />
      ) : (
        <ul className="renglones">
          {cotizacion.cargos.map((cargo) => {
            const nombre = nombreDelCargo(cargo);
            return (
              <li key={cargo.id}>
                <span className="renglon-icono">
                  {cargo.concepto === 'traslado' ? (
                    <Truck size={19} aria-hidden />
                  ) : (
                    <HandPlatter size={19} aria-hidden />
                  )}
                </span>
                <span className="recortado">{nombre}</span>
                <span className="renglon-valor">{soles(cargo.monto_cent)}</span>
                {editable && (
                  <>
                    <Boton
                      icono={Pencil}
                      nombre={`Editar ${nombre}`}
                      variante="tenue"
                      onClick={() => {
                        setAbierto(cargo);
                      }}
                    />
                    <Boton
                      icono={X}
                      nombre={`Quitar ${nombre}`}
                      variante="tenue"
                      motivo={enviando ? 'Guardando' : null}
                      onClick={() => {
                        void quitar(`${base}/${String(cargo.id)}/retiro`, nombre);
                      }}
                    />
                  </>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {abierto !== null && (
        <FormularioCorto
          titulo={abierto === 'nuevo' ? 'Agregar cargo' : `Editar ${nombreDelCargo(abierto)}`}
          campos={cotizacion.costos === null ? DEL_CARGO : [...DEL_CARGO, COSTO]}
          inicial={abierto === 'nuevo' ? {} : { ...abierto }}
          metodo={abierto === 'nuevo' ? 'crear' : 'modificar'}
          ruta={abierto === 'nuevo' ? base : `${base}/${String(abierto.id)}`}
          hecho="El cargo quedó guardado."
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

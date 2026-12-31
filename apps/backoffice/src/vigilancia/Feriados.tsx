import { useConsulta } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { Boton } from '@panel/componentes/Boton';
import { ConfirmarConMotivo } from '@panel/componentes/ConfirmarConMotivo';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import type { DefinicionDeCampo } from '@panel/formulario/campos';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { hoyEnLima } from '@panel/util/fechas';
import { fechaCorta } from '@panel/util/formato';
import { CalendarPlus, CalendarRange } from 'lucide-react';
import { useState } from 'react';

interface Feriado {
  fecha: string;
  nombre: string;
}

const NOMBRE: DefinicionDeCampo = {
  clave: 'nombre',
  etiqueta: 'Nombre',
  tipo: 'texto',
  obligatorio: true,
  maximo: 120,
};
const FECHA: DefinicionDeCampo = {
  clave: 'fecha',
  etiqueta: 'Fecha',
  tipo: 'fecha',
  obligatorio: true,
};
const MOMENTOS = [
  { valor: 'proximos', nombre: 'Próximos' },
  { valor: 'pasados', nombre: 'Pasados' },
];

export function Feriados() {
  const consulta = useConsulta<{ datos: Feriado[] }>('feriados');
  const [edicion, setEdicion] = useState<Feriado | 'nuevo' | null>(null);
  const [porQuitar, setPorQuitar] = useState<Feriado | null>(null);
  const hoy = hoyEnLima();
  const terminar = () => {
    setEdicion(null);
    setPorQuitar(null);
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const elegido = edicion === 'nuevo' ? null : edicion;
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <TablaCompleta<Feriado>
          nombre="Feriados"
          consulta={consulta}
          filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
          vacia="Agrega los feriados del año"
          icono={CalendarRange}
          claveDe={({ fecha }) => fecha}
          sinDetalle="Todo se ve en esta lista"
          accionPrincipal={
            <Boton
              icono={CalendarPlus}
              variante="principal"
              onClick={() => {
                setEdicion('nuevo');
              }}
            >
              Agregar feriado
            </Boton>
          }
          filtros={[
            {
              id: 'cuando',
              nombre: 'Cuándo',
              opciones: MOMENTOS,
              cumple: ({ fecha }, valor) => fecha >= hoy === (valor === 'proximos'),
            },
          ]}
          accionesDe={(feriado) => [
            {
              tipo: 'editar',
              alUsar: () => {
                setEdicion(feriado);
              },
            },
            {
              tipo: 'archivar',
              nombre: `Quitar ${feriado.nombre}`,
              alUsar: () => {
                setPorQuitar(feriado);
              },
            },
          ]}
          columnas={[
            {
              id: 'fecha',
              titulo: 'Fecha',
              valor: ({ fecha }) => fecha,
              celda: ({ fecha }) => fechaCorta(fecha),
            },
            { id: 'nombre', titulo: 'Nombre', valor: ({ nombre }) => nombre },
          ]}
        />
      </div>
      {edicion !== null && (
        <FormularioCorto
          titulo={elegido === null ? 'Agregar feriado' : `Feriado del ${fechaCorta(elegido.fecha)}`}
          campos={elegido === null ? [FECHA, NOMBRE] : [NOMBRE]}
          inicial={elegido === null ? {} : { nombre: elegido.nombre }}
          metodo={elegido === null ? 'crear' : 'modificar'}
          ruta={elegido === null ? RUTAS.feriados.ruta : `${RUTAS.feriados.ruta}/${elegido.fecha}`}
          hecho="El feriado quedó guardado"
          alCerrar={() => {
            setEdicion(null);
          }}
          alTerminar={terminar}
        />
      )}
      {porQuitar !== null && (
        <ConfirmarConMotivo
          titulo={`Quitar ${porQuitar.nombre}`}
          aceptar="Quitar feriado"
          ruta={`${RUTAS.feriados.ruta}/${porQuitar.fecha}/retiro`}
          alCerrar={() => {
            setPorQuitar(null);
          }}
          alTerminar={terminar}
        >
          El {fechaCorta(porQuitar.fecha)} contará como un día normal en las alertas y en los
          pronósticos.
        </ConfirmarConMotivo>
      )}
    </section>
  );
}

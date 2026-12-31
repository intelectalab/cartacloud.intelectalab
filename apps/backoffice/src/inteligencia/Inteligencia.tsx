import { useConsulta } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { Boton } from '@panel/componentes/Boton';
import { Detalle } from '@panel/componentes/Detalle';
import { SegunConsulta } from '@panel/componentes/Estados';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta } from '@panel/util/formato';
import { KeyRound, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { nombreDePlan } from '../empresas/empresa';
import { GuardarClave } from './GuardarClave';
import { aCentimos, deMilesimos } from './importe';

interface Tope {
  plan: string;
  tope_mc: number;
}

interface Gasto extends Tope {
  id: number;
  nombre: string;
  costo_mc: number;
  respuestas: number;
}

interface Vista {
  clave_guardada_en: string | null;
  clave_sirve: boolean;
  modelo: { modelo: string };
  topes: Tope[];
  empresas: Gasto[];
}

const estadoDeLaClave = ({ clave_guardada_en: guardada, clave_sirve: sirve }: Vista) => {
  if (guardada === null) return { texto: 'Falta escribirla', tono: 'atencion' };
  return sirve
    ? { texto: 'Guardada', tono: 'bien' }
    : { texto: 'Hay que escribirla de nuevo', tono: 'mal' };
};

function Contenido({ vista, recargar }: { vista: Vista; recargar: () => void }) {
  const [clave, setClave] = useState(false);
  const [tope, setTope] = useState<Tope | null>(null);
  const estado = estadoDeLaClave(vista);
  const gastado = vista.empresas.reduce((total, { costo_mc: costo }) => total + costo, 0);
  const lista = { tipo: 'lista', datos: vista, recargar } as const;
  return (
    <>
      <Detalle
        titulo="Conexión con OpenAI"
        acciones={
          <Boton
            icono={KeyRound}
            variante="principal"
            onClick={() => {
              setClave(true);
            }}
          >
            {vista.clave_guardada_en === null ? 'Escribir la clave' : 'Cambiar la clave'}
          </Boton>
        }
        datos={[
          {
            nombre: 'Clave',
            valor: <span className={`insignia insignia-${estado.tono}`}>{estado.texto}</span>,
          },
          ...(vista.clave_guardada_en === null
            ? []
            : [{ nombre: 'Se guardó', valor: fechaCorta(vista.clave_guardada_en) }]),
          { nombre: 'Modelo', valor: vista.modelo.modelo },
          { nombre: 'Gasto de este mes', valor: deMilesimos(gastado) },
        ]}
      />
      <Tarjeta
        titulo="Tope por plan"
        explica="Lo máximo que cada restaurante puede gastar en inteligencia artificial al mes. Al llegar, sigue trabajando sin ella hasta el mes siguiente."
      >
        <ul className="renglones">
          {vista.topes.map((uno) => (
            <li key={uno.plan}>
              <span>
                {nombreDePlan(uno.plan)}
                <small>{deMilesimos(uno.tope_mc)} al mes por restaurante</small>
              </span>
              <Boton
                nombre={`Cambiar el tope de ${nombreDePlan(uno.plan)}`}
                onClick={() => {
                  setTope(uno);
                }}
              >
                Cambiar
              </Boton>
            </li>
          ))}
        </ul>
      </Tarjeta>
      <Tarjeta titulo="Gasto por restaurante este mes">
        <TablaCompleta<Gasto>
          nombre="Gasto por restaurante"
          consulta={lista}
          filasDe={vista.empresas}
          vacia="El gasto de cada restaurante aparecerá aquí"
          icono={Sparkles}
          claveDe={({ id }) => String(id)}
          destinoDe={({ id }) => `/restaurantes/${String(id)}`}
          columnas={[
            { id: 'nombre', titulo: 'Restaurante', valor: ({ nombre }) => nombre },
            { id: 'plan', titulo: 'Plan', valor: ({ plan }) => nombreDePlan(plan) },
            {
              id: 'respuestas',
              titulo: 'Respuestas',
              numerica: true,
              valor: ({ respuestas }) => respuestas,
            },
            {
              id: 'gasto',
              titulo: 'Gastado',
              numerica: true,
              valor: ({ costo_mc: costo }) => costo,
              celda: ({ costo_mc: costo }) => deMilesimos(costo),
            },
            {
              id: 'tope',
              titulo: 'Tope',
              numerica: true,
              valor: ({ tope_mc: maximo }) => maximo,
              celda: ({ tope_mc: maximo }) => deMilesimos(maximo),
            },
          ]}
        />
      </Tarjeta>
      {clave && (
        <GuardarClave
          alCerrar={() => {
            setClave(false);
          }}
          alTerminar={() => {
            setClave(false);
            recargar();
          }}
        />
      )}
      {tope !== null && (
        <FormularioCorto
          titulo={`Tope del plan ${nombreDePlan(tope.plan)}`}
          campos={[
            {
              clave: 'tope_cent',
              etiqueta: 'Tope al mes por restaurante',
              tipo: 'decimal',
              decimales: 2,
              unidad: 'soles',
              maximo: 1000000,
              obligatorio: true,
            },
          ]}
          inicial={{ tope_cent: aCentimos(tope.tope_mc) }}
          ruta={`${RUTAS.inteligencia.ruta}/topes`}
          cuerpoDe={(valores) => ({ ...valores, plan: tope.plan })}
          hecho="El tope quedó actualizado"
          alCerrar={() => {
            setTope(null);
          }}
          alTerminar={() => {
            setTope(null);
            recargar();
          }}
        />
      )}
    </>
  );
}

export function Inteligencia() {
  const consulta = useConsulta<Vista>('inteligencia');
  return (
    <SegunConsulta consulta={consulta} espera="Inteligencia artificial">
      {(vista) => (
        <Contenido
          vista={vista}
          recargar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
        />
      )}
    </SegunConsulta>
  );
}

import { useAlmacenDeToken, useToken } from '@panel/acceso/contexto';
import { Entrar } from '@panel/acceso/Entrar';
import { MarcoDeAcceso } from '@panel/acceso/MarcoDeAcceso';
import { HaciaElSitio } from '@panel/acceso/SinSesion';
import { useConsulta } from '@panel/api/contexto';
import { Boton } from '@panel/componentes/Boton';
import { ErrorDeCarga, SegunConsulta } from '@panel/componentes/Estados';
import { ContextoDeSesion, type Sesion } from '@panel/estructura/sesion';
import { useMemo, useState } from 'react';
import { Navigate, useLocation } from 'react-router';
import { ActivarPaso } from './ActivarPaso';
import { Estructura } from './Estructura';

type Persona = Pick<Sesion, 'id' | 'nombre' | 'correo'> & {
  segundo_factor: boolean;
  exige_segundo_factor: boolean;
};

const NADA: ReadonlySet<string> = new Set();
const RECARGAR = () => undefined;

function ConPersona({ persona }: { persona: Persona }) {
  const sesion = useMemo<Sesion>(
    () => ({
      ...persona,
      segundoFactor: persona.segundo_factor,
      rol: null,
      capacidades: NADA,
      capacidadesDeEmpresa: NADA,
      todaLaEmpresa: true,
      locales: [],
      ayudaEncendida: true,
      recargar: RECARGAR,
    }),
    [persona],
  );
  return (
    <ContextoDeSesion value={sesion}>
      <Estructura />
    </ContextoDeSesion>
  );
}

function ConToken() {
  const almacen = useAlmacenDeToken();
  const consulta = useConsulta<Persona>('sesion');
  if (consulta.tipo === 'error') {
    return (
      <MarcoDeAcceso titulo="No pudimos abrir tu cuenta">
        <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />
        <Boton
          variante="tenue"
          onClick={() => {
            almacen.olvidar();
          }}
        >
          Usar otra cuenta
        </Boton>
      </MarcoDeAcceso>
    );
  }
  return (
    <SegunConsulta consulta={consulta} espera="Estamos preparando tu acceso">
      {(persona) =>
        persona.exige_segundo_factor && !persona.segundo_factor ? (
          <ActivarPaso
            alTerminar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
          />
        ) : (
          <ConPersona persona={persona} />
        )
      }
    </SegunConsulta>
  );
}

export function Puerta() {
  const token = useToken();
  const { pathname } = useLocation();
  const [llegoConSesion] = useState(token !== null);
  if (token !== null) return <ConToken key={token} />;
  if (llegoConSesion) return <Entrar />;
  return pathname === '/' ? <Navigate to="/ingresar" replace /> : <HaciaElSitio />;
}

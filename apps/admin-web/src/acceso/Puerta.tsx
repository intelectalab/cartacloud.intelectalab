import { useLayoutEffect, useMemo, useState } from 'react';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { ErrorDeCarga } from '../componentes/Estados';
import { Estructura } from '../estructura/Estructura';
import { ContextoDeSesion, type Sesion } from '../estructura/sesion';
import { Plato } from '../graficos/Plato';
import { useMarca } from '../marca/contexto';
import { marcaDesde } from '../marca/desde';
import { MARCA_DE_FABRICA } from '../marca/marca';
import { useAlmacenDeToken, useToken } from './contexto';
import { Entrar } from './Entrar';
import { MarcoDeAcceso } from './MarcoDeAcceso';
import { HaciaElSitio } from './SinSesion';

export interface DatosDeSesion {
  id: number;
  nombre: string;
  correo: string;
  segundo_factor: boolean;
  rol: string | null;
  capacidades: string[];
  capacidades_de_empresa?: string[];
  toda_la_empresa?: boolean;
  locales: { id: number; nombre: string; hora_corte?: string }[];
  ayuda_encendida?: boolean;
  marca?: Record<string, string | null>;
}

const marcaDe = (guardada: DatosDeSesion['marca'] = {}) =>
  marcaDesde(
    Object.fromEntries(
      Object.entries(guardada).flatMap(([clave, valor]) =>
        valor === null ? [] : [[clave, valor]],
      ),
    ),
    MARCA_DE_FABRICA,
  );

function DentroDelPanel({ datos, recargar }: { datos: DatosDeSesion; recargar: () => void }) {
  const sesion = useMemo<Sesion>(
    () => ({
      id: datos.id,
      nombre: datos.nombre,
      correo: datos.correo,
      segundoFactor: datos.segundo_factor,
      rol: datos.rol,
      capacidades: new Set(datos.capacidades),
      capacidadesDeEmpresa: new Set(datos.capacidades_de_empresa ?? datos.capacidades),
      todaLaEmpresa: datos.toda_la_empresa ?? true,
      locales: datos.locales.map(({ id, nombre, hora_corte }) => ({
        id: String(id),
        nombre,
        horaCorte: hora_corte ?? '00:00',
      })),
      ayudaEncendida: datos.ayuda_encendida ?? true,
      recargar,
    }),
    [datos, recargar],
  );
  const { usarMarca } = useMarca();
  useLayoutEffect(() => {
    usarMarca(marcaDe(datos.marca));
    return () => {
      usarMarca(MARCA_DE_FABRICA);
    };
  }, [datos.marca, usarMarca]);
  return (
    <ContextoDeSesion value={sesion}>
      <Estructura />
    </ContextoDeSesion>
  );
}

function ConSesion() {
  const almacen = useAlmacenDeToken();
  const consulta = useConsulta<DatosDeSesion>('sesion');
  if (consulta.tipo === 'lista') {
    return <DentroDelPanel datos={consulta.datos} recargar={consulta.recargar} />;
  }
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
    <div className="abriendo" role="status">
      <Plato />
      <span className="solo-lector">Abriendo tu panel</span>
    </div>
  );
}

export function Puerta() {
  const token = useToken();
  const [llegoConSesion] = useState(token !== null);
  if (token !== null) return <ConSesion key={token} />;
  return llegoConSesion ? <Entrar /> : <HaciaElSitio />;
}

import { CopyPlus } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta } from '../componentes/Estados';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { RECURSOS } from '../recursos/recursos';
import type { CopiaDeLocal } from './tipos';

const CAMPOS = RECURSOS.locales.campos.filter(({ clave }) =>
  ['nombre', 'direccion', 'ubigeo', 'codigo_sunat'].includes(clave),
);

const cuantos = (cantidad: number, uno: string, varios: string) =>
  `${String(cantidad)} ${cantidad === 1 ? uno : varios}`;

function QueSeCopia({ id }: { id: number | string }) {
  const ruta = `${RUTAS.locales.ruta}/${encodeURIComponent(id)}/copia`;
  const consulta = usePeticion('locales', ruta, (cliente, senal) =>
    cliente.leer<CopiaDeLocal>(ruta, {}, senal),
  );
  return (
    <SegunConsulta consulta={consulta} espera="Lo que se copiará aparecerá aquí">
      {(copia) => (
        <dl className="datos que-se-copia">
          {[
            ['Carta', cuantos(copia.platos, 'plato', 'platos')],
            ['Áreas de preparación', copia.areas.join(', ') || 'Ninguna'],
            [
              'Precios propios',
              copia.listas
                .map(
                  ({ nombre, precios }) => `${nombre} (${cuantos(precios, 'precio', 'precios')})`,
                )
                .join(', ') || 'Ninguno: usará los generales',
            ],
            ['Roles y permisos', copia.roles.join(', ') || 'Ninguno'],
            ['No se copia', 'Series, cajas, impresoras, mesas ni personal'],
          ].map(([nombre, valor]) => (
            <div key={nombre}>
              <dt>{nombre}</dt>
              <dd>{valor}</dd>
            </div>
          ))}
        </dl>
      )}
    </SegunConsulta>
  );
}

export function CopiarLocal({ id, nombre }: { id: number | string; nombre: string }) {
  const sesion = useSesion();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState(false);
  if (!sesion.capacidadesDeEmpresa.has('configuracion.editar')) return null;
  return (
    <>
      <Boton
        icono={CopyPlus}
        onClick={() => {
          setAbierto(true);
        }}
      >
        Copiar
      </Boton>
      {abierto && (
        <FormularioCorto
          titulo={`Copiar ${nombre}`}
          guardar="Crear local"
          campos={CAMPOS}
          ruta={`${RUTAS.locales.ruta}/${encodeURIComponent(id)}/copia`}
          hecho="El local nuevo está listo. Crea sus cajas, mesas e impresoras."
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={(respuesta) => {
            setAbierto(false);
            sesion.recargar();
            void navegar(
              conFiltros(`/configuracion/locales/${String((respuesta as { id: number }).id)}`),
            );
          }}
        >
          <QueSeCopia id={id} />
        </FormularioCorto>
      )}
    </>
  );
}

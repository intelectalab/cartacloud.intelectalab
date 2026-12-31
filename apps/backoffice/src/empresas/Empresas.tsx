import { useConsulta } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { Boton } from '@panel/componentes/Boton';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta, soles } from '@panel/util/formato';
import { Plus, Store } from 'lucide-react';
import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { EnlaceDeAcceso, type Enlace } from '../estructura/EnlaceDeAcceso';
import {
  CAMPOS_DE_ALTA,
  ESTADOS,
  nombreDe,
  nombreDeEstado,
  nombreDePlan,
  PLANES,
  type Empresa,
} from './empresa';
import { EstadoDeEmpresa } from './EstadoDeEmpresa';

const FILTROS = ['estado', 'plan', 'sin_facturar', 'desde', 'hasta'] as const;
const yaFiltrado = () => true;

export function Empresas() {
  const [parametros] = useSearchParams();
  const filtros = Object.fromEntries(FILTROS.map((filtro) => [filtro, parametros.get(filtro)]));
  const consulta = useConsulta<{ datos: Empresa[] }>('empresas', filtros);
  const [creando, setCreando] = useState(false);
  const [enlace, setEnlace] = useState<Enlace | null>(null);
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <TablaCompleta<Empresa>
          nombre="Restaurantes"
          consulta={consulta}
          filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
          vacia="Aquí aparecerá cada restaurante que use CartaCloud"
          icono={Store}
          claveDe={({ id }) => String(id)}
          destinoDe={({ id }) => `/restaurantes/${String(id)}`}
          accionPrincipal={
            <Boton
              icono={Plus}
              variante="principal"
              onClick={() => {
                setCreando(true);
              }}
            >
              Nuevo restaurante
            </Boton>
          }
          filtros={[
            {
              id: 'estado',
              nombre: 'Estado',
              opciones: ESTADOS,
              cumple: yaFiltrado,
            },
            {
              id: 'plan',
              nombre: 'Plan',
              opciones: PLANES,
              cumple: yaFiltrado,
            },
            {
              id: 'sin_facturar',
              nombre: 'Facturación',
              opciones: [
                { valor: 'si', nombre: 'Con un local sin facturar' },
                { valor: 'no', nombre: 'Al día' },
              ],
              cumple: yaFiltrado,
            },
          ]}
          columnas={[
            { id: 'nombre', titulo: 'Restaurante', valor: nombreDe },
            { id: 'ruc', titulo: 'RUC', valor: ({ ruc }) => ruc },
            { id: 'plan', titulo: 'Plan', valor: ({ plan }) => nombreDePlan(plan) },
            {
              id: 'estado',
              titulo: 'Estado',
              valor: ({ estado_suscripcion: estado }) => nombreDeEstado(estado),
              celda: ({ estado_suscripcion: estado }) => <EstadoDeEmpresa estado={estado} />,
            },
            {
              id: 'mensualidad',
              titulo: 'Mensualidad',
              numerica: true,
              valor: ({ mensualidad_cent: mensualidad }) => mensualidad,
              celda: ({ mensualidad_cent: mensualidad }) =>
                mensualidad === null ? 'Sin definir' : soles(mensualidad),
            },
            { id: 'alta', titulo: 'Alta', valor: ({ creado_en: alta }) => fechaCorta(alta) },
            { id: 'locales', titulo: 'Locales', numerica: true, valor: ({ locales }) => locales },
            {
              id: 'ultimo',
              titulo: 'Último día con ventas',
              valor: ({ ultimo_dia: dia }) => dia,
              celda: ({ ultimo_dia: dia }) => (dia === null ? 'Sin ventas' : fechaCorta(dia)),
            },
          ]}
        />
      </div>
      {creando && (
        <FormularioCorto
          titulo="Nuevo restaurante"
          campos={CAMPOS_DE_ALTA}
          inicial={{ plan: 'local', estado_suscripcion: 'prueba' }}
          ruta={RUTAS.empresas.ruta}
          guardar="Crear restaurante"
          hecho="El restaurante ya está creado"
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={(respuesta) => {
            setCreando(false);
            setEnlace(respuesta as Enlace);
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
      {enlace !== null && (
        <EnlaceDeAcceso
          de="su administrador"
          enlace={enlace}
          alCerrar={() => {
            setEnlace(null);
          }}
        />
      )}
    </section>
  );
}

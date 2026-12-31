import { useConsulta } from '@panel/api/contexto';
import { Boton } from '@panel/componentes/Boton';
import { Pestanas } from '@panel/componentes/Pestanas';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta } from '@panel/util/formato';
import { ArrowUpRight, FileText, Newspaper, Plus, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { comoRuta, direccionPublica, ESTADOS, SITIO, type Resumen } from './documento';
import { Estado } from './Estado';

const TIPOS = {
  pagina: { nombre: 'Páginas', nueva: 'Nueva página', vacia: 'Todavía no hay páginas' },
  articulo: { nombre: 'Blog', nueva: 'Nuevo artículo', vacia: 'Todavía no hay artículos' },
} as const;

const ESTADOS_PARA_FILTRAR = Object.entries(ESTADOS).map(([valor, { nombre }]) => ({
  valor,
  nombre,
}));

const RUTA_VALIDA = {
  regla: /^\/[a-z0-9-]+(\/[a-z0-9-]+)*$/,
  mensaje: 'Empieza con / y usa solo minúsculas, números y guiones, como /promociones.',
};

function Lista({
  tipo,
  consulta,
}: {
  tipo: keyof typeof TIPOS;
  consulta: ReturnType<typeof useConsulta<{ datos: Resumen[] }>>;
}) {
  const [creando, setCreando] = useState(false);
  const { nombre, nueva, vacia } = TIPOS[tipo];
  const filas =
    consulta.tipo === 'lista' ? consulta.datos.datos.filter((fila) => fila.tipo === tipo) : [];
  const cerrar = () => {
    setCreando(false);
  };
  return (
    <>
      <TablaCompleta<Resumen>
        nombre={nombre}
        consulta={consulta}
        filasDe={filas}
        vacia={vacia}
        icono={tipo === 'articulo' ? Newspaper : FileText}
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/sitio/${String(id)}`}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            {nueva}
          </Boton>
        }
        filtros={[
          {
            id: 'estado',
            nombre: 'Estado',
            opciones: ESTADOS_PARA_FILTRAR,
            cumple: ({ estado }, valor) => estado === valor,
          },
        ]}
        columnas={[
          { id: 'titulo', titulo: 'Título', valor: ({ titulo }) => titulo },
          { id: 'ruta', titulo: 'Dirección', valor: direccionPublica },
          {
            id: 'estado',
            titulo: 'Estado',
            valor: ({ estado }) => ESTADOS[estado].nombre,
            celda: ({ estado }) => <Estado estado={estado} />,
          },
          { id: 'cambiado', titulo: 'Último cambio', valor: (f) => fechaCorta(f.cambiado_en) },
        ]}
      />
      {creando && (
        <FormularioCorto
          titulo={nueva}
          campos={[
            { clave: 'titulo', etiqueta: 'Título', tipo: 'texto', maximo: 160, obligatorio: true },
            {
              clave: 'ruta',
              etiqueta: 'Dirección',
              tipo: 'texto',
              maximo: 120,
              obligatorio: true,
              ayuda: 'Se arma sola con el título. Puedes cambiarla.',
              patron: RUTA_VALIDA,
            },
          ]}
          ruta="/v1/sitio"
          guardar="Crear borrador"
          hecho="Borrador creado"
          cuerpoDe={(valores) => ({ ...valores, tipo, contenido: { secciones: [] } })}
          alElegir={(clave, valor): Record<string, string> =>
            clave === 'titulo' ? { ruta: comoRuta(String(valor)) } : {}
          }
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </>
  );
}

export function Paginas() {
  const consulta = useConsulta<{ datos: Resumen[] }>('sitio');
  const ajustes =
    consulta.tipo === 'lista'
      ? consulta.datos.datos.find(({ tipo }) => tipo === 'ajustes')
      : undefined;
  return (
    <>
      <div className="accesos">
        {ajustes !== undefined && (
          <Link className="boton boton-secundario" to={`/sitio/${String(ajustes.id)}`}>
            <SlidersHorizontal size={17} aria-hidden />
            Menú, contacto y planes
          </Link>
        )}
        <a className="boton boton-tenue" href={SITIO} target="_blank" rel="noreferrer">
          <ArrowUpRight size={17} aria-hidden />
          Ver el sitio
        </a>
      </div>
      <Pestanas
        nombre="Contenido del sitio"
        pestanas={(['pagina', 'articulo'] as const).map((tipo) => ({
          id: tipo,
          nombre: TIPOS[tipo].nombre,
          contenido: <Lista key={tipo} tipo={tipo} consulta={consulta} />,
        }))}
      />
    </>
  );
}

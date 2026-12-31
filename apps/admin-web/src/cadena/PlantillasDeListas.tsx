import { ListChecks, Plus } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { FormularioDePlantilla } from './FormularioDePlantilla';
import { MOMENTOS, OPCIONES_DE_MOMENTO, type Plantilla } from './tipos';

export function PlantillasDeListas() {
  const [creando, setCreando] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <Tarjeta
      titulo="Listas de control"
      explica="Lo que se revisa al abrir, al cerrar o en una auditoría. Valen para todos tus locales y se llenan en Personal."
    >
      <TablaPorCursor<Plantilla>
        nombre="listas de control"
        ruta="listasDeControl"
        parametros={{}}
        version={version}
        icono={ListChecks}
        vacia="Tus listas aparecerán aquí"
        filtros={[
          { id: 'momento', nombre: 'Tipo', opciones: OPCIONES_DE_MOMENTO },
          {
            id: 'activas',
            nombre: 'Estado',
            opciones: [
              { valor: 'true', nombre: 'Activas' },
              { valor: 'false', nombre: 'Archivadas' },
            ],
          },
        ]}
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/configuracion/listas-control/${String(id)}`}
        columnas={[
          {
            id: 'nombre',
            titulo: 'Lista',
            valor: ({ nombre }) => nombre,
            insignia: ({ activa }) => (activa ? null : 'archivada'),
          },
          { id: 'momento', titulo: 'Tipo', valor: ({ momento }) => MOMENTOS[momento] },
          { id: 'puntos', titulo: 'Puntos', numerica: true, valor: ({ puntos }) => puntos },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Nueva lista
          </Boton>
        }
      />
      {creando && (
        <FormularioDePlantilla
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={() => {
            setCreando(false);
            setVersion(version + 1);
          }}
        />
      )}
    </Tarjeta>
  );
}

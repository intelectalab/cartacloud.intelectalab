import { CrearContrasena } from '@panel/acceso/CrearContrasena';
import { Vacio } from '@panel/componentes/Estados';
import { PantallaCaida } from '@panel/componentes/PantallaCaida';
import { Volver } from '@panel/estructura/Volver';
import { Compass } from 'lucide-react';
import { Link, Navigate, type RouteObject } from 'react-router';
import { Ayuda } from './estructura/Ayuda';
import { Puerta } from './estructura/Puerta';
import { FichaDeInteresado } from './interesados/FichaDeInteresado';
import { Interesados } from './interesados/Interesados';
import { EditorDeDocumento } from './sitio/EditorDeDocumento';
import { Paginas } from './sitio/Paginas';

export const RUTAS_DEL_EQUIPO: RouteObject[] = [
  { path: 'crear-contrasena', element: <CrearContrasena /> },
  {
    path: '/',
    element: <Puerta />,
    children: [
      {
        errorElement: <PantallaCaida />,
        children: [
          { index: true, element: <Navigate to="/interesados" replace /> },
          { path: 'interesados', element: <Interesados /> },
          {
            path: 'interesados/:id',
            element: (
              <Volver destino="/interesados" nombre="Interesados">
                <FichaDeInteresado />
              </Volver>
            ),
          },
          { path: 'sitio', element: <Paginas /> },
          {
            path: 'sitio/:id',
            element: (
              <Volver destino="/sitio" nombre="Sitio web">
                <EditorDeDocumento />
              </Volver>
            ),
          },
          { path: 'ayuda', element: <Ayuda /> },
          {
            path: '*',
            element: (
              <section className="tarjeta">
                <Vacio
                  icono={Compass}
                  titulo="No encontramos esta página"
                  accion={
                    <Link className="boton boton-principal" to="/">
                      Ir a Interesados
                    </Link>
                  }
                >
                  Revisa la dirección o vuelve al inicio.
                </Vacio>
              </section>
            ),
          },
        ],
      },
    ],
  },
];

import { CrearContrasena } from '@panel/acceso/CrearContrasena';
import { Ingresar } from '@panel/acceso/SinSesion';
import { Vacio } from '@panel/componentes/Estados';
import { PantallaCaida } from '@panel/componentes/PantallaCaida';
import { Volver } from '@panel/estructura/Volver';
import { Compass } from 'lucide-react';
import { Link, Navigate, type RouteObject } from 'react-router';
import { Correo } from './correo/Correo';
import { Empresas } from './empresas/Empresas';
import { FichaDeEmpresa } from './empresas/FichaDeEmpresa';
import { Equipo } from './equipo/Equipo';
import { Ayuda } from './estructura/Ayuda';
import { Puerta } from './estructura/Puerta';
import { FichaDeInteresado } from './interesados/FichaDeInteresado';
import { Inteligencia } from './inteligencia/Inteligencia';
import { Interesados } from './interesados/Interesados';
import { EditorDeDocumento } from './sitio/EditorDeDocumento';
import { Paginas } from './sitio/Paginas';
import { Alertas } from './vigilancia/Alertas';
import { Feriados } from './vigilancia/Feriados';
import { Numeros } from './vigilancia/Numeros';

export const RUTAS_DEL_EQUIPO: RouteObject[] = [
  { path: 'crear-contrasena', element: <CrearContrasena /> },
  { path: 'ingresar', element: <Ingresar /> },
  {
    path: '/',
    element: <Puerta />,
    children: [
      {
        errorElement: <PantallaCaida />,
        children: [
          { index: true, element: <Navigate to="/restaurantes" replace /> },
          { path: 'restaurantes', element: <Empresas /> },
          {
            path: 'restaurantes/:id',
            element: (
              <Volver destino="/restaurantes" nombre="Restaurantes">
                <FichaDeEmpresa />
              </Volver>
            ),
          },
          { path: 'alertas', element: <Alertas /> },
          { path: 'numeros', element: <Numeros /> },
          { path: 'inteligencia', element: <Inteligencia /> },
          { path: 'correo', element: <Correo /> },
          { path: 'feriados', element: <Feriados /> },
          { path: 'equipo', element: <Equipo /> },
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
                      Ir a Restaurantes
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

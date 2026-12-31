import { Archive, Pencil, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { FormularioDePlantilla } from './FormularioDePlantilla';
import { MOMENTOS, type PlantillaCompleta, type Punto } from './tipos';

export function DetalleDePlantilla() {
  const { id = '' } = useParams();
  const consulta = useConsulta<PlantillaCompleta>('listasDeControl', {}, id);
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [abierto, setAbierto] = useState<'editar' | 'archivar' | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const ruta = `${RUTAS.listasDeControl.ruta}/${id}`;
  const reactivar = async () => {
    if ((await enviar('crear', `${ruta}/alta`, undefined)) === null) return;
    avisar('bien', 'La lista está activa otra vez.');
    terminar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="La lista aparecerá aquí">
      {(plantilla) => (
        <>
          <Detalle
            titulo={plantilla.nombre}
            estado={plantilla.activa ? undefined : 'archivada'}
            datos={[
              { nombre: 'Tipo', valor: MOMENTOS[plantilla.momento] },
              { nombre: 'Puntos', valor: plantilla.items.length },
            ]}
            acciones={
              plantilla.activa ? (
                <>
                  <Boton
                    icono={Archive}
                    onClick={() => {
                      setAbierto('archivar');
                    }}
                  >
                    Archivar
                  </Boton>
                  <Boton
                    icono={Pencil}
                    variante="principal"
                    onClick={() => {
                      setAbierto('editar');
                    }}
                  >
                    Editar
                  </Boton>
                </>
              ) : (
                <Boton
                  icono={RotateCcw}
                  motivo={enviando ? 'Guardando' : null}
                  onClick={() => {
                    void reactivar();
                  }}
                >
                  Reactivar
                </Boton>
              )
            }
          >
            <AvisoDeProblema problema={problema} />
          </Detalle>
          <Tarjeta
            titulo="Qué se revisa"
            explica="El peso dice cuánto vale cada punto en el puntaje."
          >
            <TablaCompleta<Punto>
              nombre="puntos de la lista"
              consulta={consulta}
              filasDe={plantilla.items}
              vacia="Esta lista no tiene puntos"
              claveDe={(punto) => String(punto.id)}
              sinDetalle="Esta fila ya muestra todo su detalle"
              columnas={[
                { id: 'texto', titulo: 'Punto', valor: ({ texto }) => texto },
                {
                  id: 'obligatorio',
                  titulo: 'Obligatorio',
                  valor: ({ obligatorio }) => (obligatorio ? 'Sí' : 'No'),
                },
                {
                  id: 'foto',
                  titulo: 'Pide foto',
                  valor: ({ exige_foto }) => (exige_foto ? 'Sí' : 'No'),
                },
                { id: 'peso', titulo: 'Peso', numerica: true, valor: ({ peso }) => peso },
              ]}
            />
          </Tarjeta>
          {abierto === 'editar' && (
            <FormularioDePlantilla plantilla={plantilla} alCerrar={cerrar} alTerminar={terminar} />
          )}
          {abierto === 'archivar' && (
            <ConfirmarConMotivo
              titulo={`Archivar ${plantilla.nombre}`}
              aceptar="Archivar"
              ruta={`${ruta}/baja`}
              alCerrar={cerrar}
              alTerminar={() => {
                avisar('bien', 'La lista quedó archivada.');
                terminar();
              }}
            >
              Ya no se podrá empezar. Las que ya se llenaron se conservan.
            </ConfirmarConMotivo>
          )}
        </>
      )}
    </SegunConsulta>
  );
}

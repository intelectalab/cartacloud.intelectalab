import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useSesion } from '../estructura/sesion';
import { Campo } from '../formulario/Campo';
import { Relacion } from '../recursos/Relacion';
import type { Persona } from './tipos';

const EMPRESA = 'empresa';
const ROL = {
  clave: 'rol_id',
  etiqueta: 'Rol',
  tipo: 'relacion',
  recurso: 'roles',
  obligatorio: true,
} as const;

export function AsignarRol({
  persona,
  alCerrar,
  alTerminar,
}: {
  persona: Persona;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const sesion = useSesion();
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const ocupados = new Set(
    persona.asignaciones.map(({ local_id }) => (local_id === null ? EMPRESA : String(local_id))),
  );
  const lugares = [
    ...(sesion.capacidadesDeEmpresa.has('usuario.gestionar')
      ? [{ valor: EMPRESA, nombre: 'Toda la empresa' }]
      : []),
    ...sesion.locales.map(({ id, nombre }) => ({ valor: id, nombre })),
  ].filter(({ valor }) => !ocupados.has(valor));
  const [rol, setRol] = useState('');
  const [lugar, setLugar] = useState<string | null>(null);
  const motivo = enviando
    ? 'Guardando'
    : rol === ''
      ? 'Elige un rol'
      : lugar === null
        ? 'Elige dónde trabaja'
        : null;

  const guardar = async () => {
    const hecho = await enviar(
      'crear',
      `${RUTAS.usuarios.ruta}/${String(persona.id)}/asignaciones`,
      { rol_id: Number(rol), local_id: lugar === EMPRESA ? null : Number(lugar) },
    );
    if (hecho === null) return;
    avisar('bien', `${persona.nombre} ya tiene su rol.`);
    alTerminar();
  };

  return (
    <PanelLateral
      titulo={`Asignar un rol a ${persona.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              void guardar();
            }}
          >
            Asignar
          </Boton>
        </>
      }
    >
      <div className="campos">
        <AvisoDeProblema problema={problema} />
        <Campo
          campo={ROL}
          valor={rol}
          alCambiar={() => undefined}
          relacion={
            <Relacion
              recurso="roles"
              nombre="Rol"
              valor={rol}
              invalida={false}
              version={0}
              alElegir={setRol}
            />
          }
        />
        <div className="campo">
          <span className="campo-nombre">Dónde</span>
          <ListaDesplegable
            nombre="Dónde"
            valor={lugar}
            opciones={lugares}
            sinOpciones="Ya tiene un rol en cada lugar"
            alElegir={setLugar}
          />
        </div>
      </div>
    </PanelLateral>
  );
}

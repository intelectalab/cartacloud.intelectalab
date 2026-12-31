import { Archive, Pencil } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { ArchivarRecurso } from '../recursos/ArchivarRecurso';
import { FormularioDeRecurso } from '../recursos/FormularioDeRecurso';
import { RECURSOS, TOPES } from '../recursos/recursos';
import { Permisos } from './Permisos';
import type { Rol } from './tipos';

function Ficha({ rol, recargar }: { rol: Rol; recargar: () => void }) {
  const [abierto, setAbierto] = useState<'editar' | 'archivar' | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  const archivado = rol.activo ? null : 'Este rol está archivado';
  const deFabrica = rol.de_fabrica ? 'Un rol de fábrica no se archiva' : null;
  return (
    <>
      <Detalle
        titulo={rol.nombre}
        estado={rol.activo ? (rol.de_fabrica ? 'de fábrica' : undefined) : 'archivado'}
        datos={[
          { nombre: 'Descuento máximo', valor: TOPES.descuento(rol.tope_descuento_bp, rol) },
          { nombre: 'Cortesía máxima', valor: TOPES.cortesia(rol.tope_cortesia_cent, rol) },
          { nombre: 'Faltante máximo', valor: TOPES.faltante(rol.tope_faltante_cent, rol) },
          { nombre: 'PIN para entrar a la caja', valor: rol.pide_pin ? 'Lo pide' : 'No lo pide' },
          {
            nombre: 'Autorizarse por su cuenta',
            valor: rol.autoriza_lo_propio ? 'Puede' : 'Debe hacerlo otra persona',
          },
        ]}
        acciones={
          <>
            <Boton
              icono={Pencil}
              motivo={archivado}
              onClick={() => {
                setAbierto('editar');
              }}
            >
              Editar
            </Boton>
            <Boton
              icono={Archive}
              motivo={archivado ?? deFabrica}
              onClick={() => {
                setAbierto('archivar');
              }}
            >
              Archivar
            </Boton>
          </>
        }
      />
      <Permisos
        key={String(rol.id)}
        rol={rol}
        motivo={
          archivado ??
          (rol.de_fabrica ? 'Los roles de fábrica no cambian. Crea una copia para ajustarla' : null)
        }
      />
      {abierto === 'editar' && (
        <FormularioDeRecurso recurso="roles" fila={rol} alCerrar={cerrar} alGuardar={terminar} />
      )}
      {abierto === 'archivar' && (
        <ArchivarRecurso
          recurso={RECURSOS.roles}
          fila={rol}
          alCerrar={cerrar}
          alArchivar={terminar}
        />
      )}
    </>
  );
}

export function DetalleDeRol() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Rol>('roles', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus permisos y topes aparecerán aquí">
      {(rol) => (
        <Ficha
          rol={rol}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

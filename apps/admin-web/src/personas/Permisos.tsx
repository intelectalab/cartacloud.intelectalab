import { Building2, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { usePeticion, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { SegunConsulta } from '../componentes/Estados';
import { Globo } from '../componentes/Globo';
import { Interruptor } from '../componentes/Interruptor';
import { Tarjeta } from '../componentes/Tarjeta';
import { AnilloDeAvance } from '../graficos/Anillo';
import type { Permiso, Rol } from './tipos';

const GRUPOS: Record<string, string> = {
  venta: 'Venta',
  sensible: 'Acciones delicadas',
  caja: 'Caja',
  catalogo: 'Carta y precios',
  recetas: 'Recetas',
  inventario: 'Inventario',
  personal: 'Personal',
  reportes: 'Reportes',
  admin: 'Administración',
  cadena: 'Cadena',
};
const ORDEN = Object.keys(GRUPOS);
const posicion = (grupo: string) => {
  const lugar = ORDEN.indexOf(grupo);
  return lugar === -1 ? ORDEN.length : lugar;
};

function Lista({
  rol,
  permisos,
  motivo,
}: {
  rol: Rol;
  permisos: readonly Permiso[];
  motivo: string | null;
}) {
  const { enviar } = useEnvio();
  const avisar = useAvisar();
  const [concedidos, setConcedidos] = useState<ReadonlySet<string>>(() => new Set(rol.capacidades));
  const [guardando, setGuardando] = useState(false);
  const [retirando, setRetirando] = useState<Permiso | null>(null);
  const ruta = `${RUTAS.roles.ruta}/${String(rol.id)}/permisos`;
  const anotar = ({ codigo }: Permiso, tiene: boolean) => {
    setConcedidos((antes) => {
      const ahora = new Set(antes);
      if (tiene) ahora.add(codigo);
      else ahora.delete(codigo);
      return ahora;
    });
  };
  const dar = async (permiso: Permiso) => {
    setGuardando(true);
    const hecho = await enviar('crear', ruta, { permiso: permiso.codigo }, (problema) => {
      avisar('mal', problema.detalle);
    });
    if (hecho !== null) anotar(permiso, true);
    setGuardando(false);
  };
  const grupos = [...Map.groupBy(permisos, ({ grupo }) => grupo)].sort(
    ([a], [b]) => posicion(a) - posicion(b),
  );

  return (
    <div className="permisos">
      {grupos.map(([grupo, lista]) => (
        <section key={grupo}>
          <div className="permisos-cabeza">
            <h3>{GRUPOS[grupo] ?? 'Otros'}</h3>
            <AnilloDeAvance
              hecho={lista.filter(({ codigo }) => concedidos.has(codigo)).length}
              total={lista.length}
            />
          </div>
          <ul>
            {lista.map((permiso) => {
              const tiene = concedidos.has(permiso.codigo);
              return (
                <li key={permiso.codigo} className="permiso">
                  <span>
                    {permiso.descripcion}
                    {permiso.sensible && (
                      <Globo texto="Permiso delicado: dalo solo a personas de confianza">
                        <span className="delicado">
                          <ShieldAlert size={16} aria-hidden />
                          <span className="solo-lector">Permiso delicado</span>
                        </span>
                      </Globo>
                    )}
                    {permiso.alcance === 'empresa' && (
                      <Globo texto="Solo funciona si el rol es para toda la empresa">
                        <span className="tenue ancla">
                          <Building2 size={16} aria-hidden />
                          <span className="solo-lector">Para toda la empresa</span>
                        </span>
                      </Globo>
                    )}
                  </span>
                  <Interruptor
                    nombre={permiso.descripcion}
                    encendido={tiene}
                    motivo={motivo ?? (guardando ? 'Guardando' : null)}
                    alCambiar={() => {
                      if (tiene) setRetirando(permiso);
                      else void dar(permiso);
                    }}
                  />
                </li>
              );
            })}
          </ul>
        </section>
      ))}
      {retirando !== null && (
        <ConfirmarConMotivo
          titulo="Retirar un permiso"
          aceptar="Retirar"
          ruta={`${ruta}/retiro`}
          datos={{ permiso: retirando.codigo }}
          alCerrar={() => {
            setRetirando(null);
          }}
          alTerminar={() => {
            anotar(retirando, false);
            setRetirando(null);
          }}
        >
          Quienes tienen el rol {rol.nombre} ya no podrán: <strong>{retirando.descripcion}</strong>.
        </ConfirmarConMotivo>
      )}
    </div>
  );
}

export function Permisos({ rol, motivo }: { rol: Rol; motivo: string | null }) {
  const consulta = usePeticion('roles', 'capacidades', (cliente, senal) =>
    cliente.leer<{ datos: Permiso[] }>('/v1/capacidades', {}, senal),
  );
  return (
    <Tarjeta
      titulo="Permisos"
      explica="Cada cambio se guarda al momento y vale para todas las personas con este rol."
    >
      <SegunConsulta consulta={consulta} espera="Sus permisos aparecerán aquí">
        {({ datos }) => <Lista rol={rol} permisos={datos} motivo={motivo} />}
      </SegunConsulta>
    </Tarjeta>
  );
}

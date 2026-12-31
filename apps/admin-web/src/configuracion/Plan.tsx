import { PackageOpen } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';

interface Suscripcion {
  ruc: string;
  plan: 'mostrador' | 'local' | 'cadena';
  estado_suscripcion: 'prueba' | 'activa' | 'en_gracia' | 'solo_lectura' | 'suspendida' | 'baja';
}

const PLANES: Record<Suscripcion['plan'], string> = {
  mostrador: 'Mostrador',
  local: 'Local',
  cadena: 'Cadena',
};

const ESTADOS: Record<Suscripcion['estado_suscripcion'], { nombre: string; tono: string }> = {
  prueba: { nombre: 'En prueba', tono: 'acento' },
  activa: { nombre: 'Activa', tono: 'bien' },
  en_gracia: { nombre: 'Pago pendiente', tono: 'atencion' },
  solo_lectura: { nombre: 'Solo consulta', tono: 'atencion' },
  suspendida: { nombre: 'Suspendida', tono: 'mal' },
  baja: { nombre: 'De baja', tono: 'neutro' },
};

export function Plan() {
  const consulta = useConsulta<Suscripcion>('plan');
  return (
    <Tarjeta titulo="Plan" explica="Para cambiar de plan, comunícate con soporte.">
      <SegunConsulta consulta={consulta} icono={PackageOpen} espera="Tu plan aparecerá aquí">
        {({ ruc, plan, estado_suscripcion }) => (
          <dl className="datos">
            <div>
              <dt>Plan</dt>
              <dd>{PLANES[plan]}</dd>
            </div>
            <div>
              <dt>Suscripción</dt>
              <dd>
                <span className={`insignia insignia-${ESTADOS[estado_suscripcion].tono}`}>
                  {ESTADOS[estado_suscripcion].nombre}
                </span>
              </dd>
            </div>
            <div>
              <dt>RUC</dt>
              <dd>{ruc}</dd>
            </div>
          </dl>
        )}
      </SegunConsulta>
    </Tarjeta>
  );
}

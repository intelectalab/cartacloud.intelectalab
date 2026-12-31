import { TicketPercent, X } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Hoja } from '../componentes/Hoja';
import type { Cuenta } from '../datos/tipos';
import { totalesConOfertas } from '../estado/calculos';
import { useFoto, useHacer, usePersona, useTienda } from '../estado/contexto';
import { ponerCupon, quitarCupon } from '../operaciones/cupones';
import { soles } from '../util/dinero';

export function Cupones({ cuenta, alCerrar }: { cuenta: Cuenta; alCerrar: () => void }) {
  const foto = useFoto();
  const { servidor } = useTienda();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [codigo, setCodigo] = useState('');
  const { promociones } = totalesConOfertas(foto, cuenta);
  return (
    <Hoja
      titulo="Cupón"
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="principal"
          grande
          ancho
          motivo={ocupado ? 'Comprobando' : codigo.trim() === '' ? 'Escribe el código' : null}
          onClick={() => {
            void hacer((puesto) =>
              ponerCupon(puesto, servidor, persona.id, { cuentaId: cuenta.id, codigo }),
            ).then((hecha) => {
              if (hecha) setCodigo('');
            });
          }}
        >
          Usar cupón
        </Boton>
      }
    >
      <div className="formulario">
        <Campo nombre="Código" valor={codigo} alCambiar={setCodigo} largo={40} enfocar />
        <ul className="lista-simple">
          {cuenta.cupones.map((cupon) => {
            const aplicada = promociones.find(({ cuponId }) => cuponId === cupon.cuponId);
            return (
              <li key={cupon.cuponId}>
                <TicketPercent size={18} aria-hidden />
                <span>
                  {cupon.codigo}
                  <small>
                    {aplicada
                      ? `${aplicada.nombre}, - ${soles(aplicada.descuentoCent)}`
                      : 'Esta cuenta todavía no cumple sus condiciones'}
                  </small>
                </span>
                <Boton
                  icono={X}
                  nombre={`Quitar ${cupon.codigo}`}
                  variante="tenue"
                  onClick={() => {
                    void hacer((puesto) =>
                      quitarCupon(puesto, persona.id, {
                        cuentaId: cuenta.id,
                        cuponId: cupon.cuponId,
                      }),
                    );
                  }}
                />
              </li>
            );
          })}
        </ul>
      </div>
    </Hoja>
  );
}

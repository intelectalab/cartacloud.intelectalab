import { KeyRound, TabletSmartphone } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import { ActivarDelSalon } from './ActivarDelSalon';
import { relojDesfasado, USOS_DEL_SALON, type EquipoDelSalon } from './tipos';

export function EquiposDelSalon() {
  const { local } = useFiltros();
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<'activar' | EquipoDelSalon | null>(null);
  const [version, setVersion] = useState(0);
  const recargar = () => {
    setAbierto(null);
    setVersion((anterior) => anterior + 1);
  };
  return (
    <Tarjeta
      titulo="Equipos de mozo y cocina"
      explica="Puedes activar todos los que necesites en cada local. No cobran ni usan series."
      accion={
        <Boton
          icono={KeyRound}
          variante="principal"
          onClick={() => {
            setAbierto('activar');
          }}
        >
          Activar equipo
        </Boton>
      }
    >
      <TablaPorCursor<EquipoDelSalon>
        nombre="equipos de mozo y cocina"
        ruta="equiposDelSalon"
        parametros={{ local_id: local }}
        version={version}
        icono={TabletSmartphone}
        vacia="Todavía no hay equipos de mozo ni de cocina"
        columnas={[
          { id: 'nombre', titulo: 'Equipo', valor: ({ nombre }) => nombre },
          {
            id: 'modo',
            titulo: 'Uso',
            valor: ({ modo }) => USOS_DEL_SALON.find(({ valor }) => valor === modo)?.nombre ?? '',
          },
          { id: 'local', titulo: 'Local', valor: (fila) => fila.local },
          {
            id: 'contacto',
            titulo: 'Última conexión',
            valor: ({ ultimo_contacto, desfase_ms }) =>
              ultimo_contacto === null
                ? 'Todavía no se conecta'
                : `${fechaCorta(ultimo_contacto)}${relojDesfasado(desfase_ms) ? '. Corrige su hora' : ''}`,
          },
        ]}
        claveDe={({ id }) => id}
        accionesDe={(equipo) => [
          {
            tipo: 'archivar',
            nombre: 'Retirar',
            alUsar: () => {
              setAbierto(equipo);
            },
          },
        ]}
      />
      {abierto === 'activar' && <ActivarDelSalon local={local} alCerrar={recargar} />}
      {abierto !== null && abierto !== 'activar' && (
        <ConfirmarConMotivo
          titulo={`Retirar ${abierto.nombre}`}
          aceptar="Retirar"
          minimo={10}
          ruta={`${RUTAS.equiposDelSalon.ruta}/${abierto.id}/retiro`}
          alCerrar={() => {
            setAbierto(null);
          }}
          alTerminar={() => {
            avisar('bien', 'El equipo quedó retirado.');
            recargar();
          }}
        >
          Dejará de funcionar. Para volver a usarlo necesitará un código nuevo.
        </ConfirmarConMotivo>
      )}
    </Tarjeta>
  );
}

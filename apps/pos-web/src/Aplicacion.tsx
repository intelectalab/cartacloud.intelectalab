import { useEffect, useState, useSyncExternalStore } from 'react';
import { Plato } from './componentes/Plato';
import { ContextoDePersona, ContextoDeTienda } from './estado/contexto';
import type { Tienda } from './estado/tienda';
import { Entrar } from './pantallas/Entrar';
import { Pantallazo } from './pantallas/Pantallazo';
import { Preparando } from './pantallas/Preparando';
import { Puesto } from './pantallas/Puesto';
import { Registro } from './pantallas/Registro';

const MODOS_DE_CAJA = ['caja', 'mostrador'];

export function Aplicacion({ tienda }: { tienda: Tienda }) {
  const foto = useSyncExternalStore(tienda.escuchar, tienda.leer);
  const [personaId, setPersonaId] = useState<number | null>(null);
  useEffect(() => tienda.iniciar(), [tienda]);

  if (foto === null) {
    return (
      <div className="abriendo">
        <Plato />
      </div>
    );
  }
  const { equipo, carta } = foto;
  const persona = carta.usuario.find(({ id }) => id === personaId);
  const contenido = () => {
    if (equipo === null) return <Registro />;
    if (!MODOS_DE_CAJA.includes(equipo.modo)) {
      return (
        <Pantallazo titulo="Este equipo no es de caja">
          Las pantallas de mozo y cocina necesitan compartir las mesas dentro del local, y eso
          todavía no está disponible. Registra este equipo como caja o mostrador.
        </Pantallazo>
      );
    }
    if (!carta.local.some(({ id }) => id === equipo.localId) || carta.empresa.length === 0) {
      return <Preparando />;
    }
    if (persona === undefined) return <Entrar alEntrar={setPersonaId} />;
    return (
      <ContextoDePersona value={persona}>
        <Puesto
          alSalir={() => {
            setPersonaId(null);
          }}
        />
      </ContextoDePersona>
    );
  };
  return <ContextoDeTienda value={tienda}>{contenido()}</ContextoDeTienda>;
}

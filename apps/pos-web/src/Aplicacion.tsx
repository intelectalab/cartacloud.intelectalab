import { useEffect, useState, useSyncExternalStore, type ReactNode } from 'react';
import { Plato } from './componentes/Plato';
import { useVestirDeMarca } from './estado/aplicacion';
import { ContextoDePersona, ContextoDeTienda } from './estado/contexto';
import type { Tienda } from './estado/tienda';
import { Entrar } from './pantallas/Entrar';
import { Cocina } from './pantallas/Cocina';
import { Preparando } from './pantallas/Preparando';
import { Puesto } from './pantallas/Puesto';
import { Registro } from './pantallas/Registro';

function Vestido({ children }: { children: ReactNode }) {
  useVestirDeMarca();
  return children;
}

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
  const salir = () => {
    setPersonaId(null);
  };
  const contenido = () => {
    if (equipo === null) return <Registro />;
    if (!carta.local.some(({ id }) => id === equipo.localId) || carta.empresa.length === 0) {
      return <Preparando />;
    }
    if (persona === undefined) return <Entrar alEntrar={setPersonaId} />;
    return (
      <ContextoDePersona value={persona}>
        {equipo.modo === 'cocina' ? <Cocina alSalir={salir} /> : <Puesto alSalir={salir} />}
      </ContextoDePersona>
    );
  };
  return (
    <ContextoDeTienda value={tienda}>
      <Vestido>{contenido()}</Vestido>
    </ContextoDeTienda>
  );
}

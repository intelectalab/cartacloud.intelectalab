import { BellRing, PrinterX, ServerOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { useFoto, useHacer, useNodo, usePersona, useTienda } from '../estado/contexto';
import { Impresiones } from './Impresiones';

const CAIDO = {
  caja: 'Sin conexión con el programa del local. Vende desde Pedidos y avisa tú a cocina; las mesas que ya ves se pueden cobrar.',
  otro: 'Sin conexión con el programa del local. Avisa en caja: aquí no se puede pedir hasta que vuelva.',
};

export function AvisosDelNodo({ alConectar }: { alConectar: () => void }) {
  const { equipo } = useFoto();
  const { enlace } = useTienda();
  const persona = usePersona();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const { conexion, problema, trabajos, comandas } = useNodo();
  const [viendo, setViendo] = useState(false);
  const conCaja = equipo?.cajaId != null;
  const listas =
    equipo?.modo === 'cocina'
      ? []
      : comandas.filter(({ estado, mozoId }) => estado === 'listo' && mozoId === persona.id);
  const avisadas = useRef(new Set<string>());
  useEffect(() => {
    for (const { comandaId, mesaTexto } of listas) {
      if (avisadas.current.has(comandaId)) continue;
      avisadas.current.add(comandaId);
      avisar('bien', `${mesaTexto}: el pedido está listo.`);
    }
  });
  const [primero] = trabajos;
  return (
    <>
      {(conexion === 'caido' || (conexion === 'sin_nodo' && !conCaja)) && (
        <div className="franja franja-atencion" role="alert">
          <ServerOff size={18} aria-hidden />
          <span>
            {conexion === 'sin_nodo'
              ? 'Conecta este equipo al programa del local para empezar.'
              : (problema ?? (conCaja ? CAIDO.caja : CAIDO.otro))}
          </span>
          <Boton onClick={alConectar}>{conexion === 'sin_nodo' ? 'Conectar' : 'Revisar'}</Boton>
        </div>
      )}
      {primero && (
        <div className="franja franja-mal" role="alert">
          <PrinterX size={18} aria-hidden />
          <span>
            {trabajos.length === 1
              ? `No se imprimió en ${primero.impresora}: ${primero.titulo}.`
              : `${String(trabajos.length)} impresiones no salieron.`}
          </span>
          <Boton
            onClick={() => {
              setViendo(true);
            }}
          >
            Resolver
          </Boton>
        </div>
      )}
      {listas.map(({ comandaId, mesaTexto, items }) => (
        <div key={comandaId} className="franja franja-bien" role="status">
          <BellRing size={18} aria-hidden />
          <span>
            {mesaTexto} listo: {items.map(({ texto }) => texto).join(', ')}
          </span>
          <Boton
            motivo={ocupado ? 'Guardando' : null}
            onClick={() => {
              void hacer(() => enlace.avanzarComanda(persona.id, comandaId, 'entregado'));
            }}
          >
            Entregado
          </Boton>
        </div>
      ))}
      {viendo && (
        <Impresiones
          alCerrar={() => {
            setViendo(false);
          }}
        />
      )}
    </>
  );
}

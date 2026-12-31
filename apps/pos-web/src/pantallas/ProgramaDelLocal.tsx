import { Printer, Server, ServerOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Hoja } from '../componentes/Hoja';
import { leerAjuste } from '../datos/base';
import { useFoto, useHacer, useNodo, usePersona, useTienda } from '../estado/contexto';

const AQUI = '127.0.0.1';
const ESTADOS: Record<string, string> = {
  lista: 'Lista',
  sin_respuesta: 'No responde',
  sin_papel: 'Sin papel',
  abierta: 'Con la tapa abierta',
};

export function ProgramaDelLocal({ alCerrar }: { alCerrar: () => void }) {
  const { enlace, puesto } = useTienda();
  const { carta, equipo } = useFoto();
  const persona = usePersona();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const { conexion, problema, impresoras } = useNodo();
  const [direccion, setDireccion] = useState(carta.nodo_local[0]?.ip ?? AQUI);
  const [elegida, setElegida] = useState<number | null>(null);
  useEffect(() => {
    void leerAjuste(puesto.base, 'nodo').then((nodo) => {
      if (nodo === undefined) return;
      setDireccion(nodo.direccion.replace('http://', '').replace(/:9180$/, ''));
      setElegida(nodo.impresoraId);
    });
  }, [puesto]);
  const conectado = conexion === 'conectado';
  const Icono = conectado ? Server : ServerOff;
  const paraComprobantes = carta.impresora.filter(({ uso }) => uso !== 'comanda');
  const actual = paraComprobantes.find(({ id }) => id === elegida) ?? paraComprobantes[0];
  return (
    <Hoja titulo="Programa del local" alCerrar={alCerrar}>
      <div className="estado">
        <div className="dato">
          <Icono size={21} aria-hidden />
          <div>
            <strong>
              {conectado
                ? 'Conectado'
                : conexion === 'sin_nodo'
                  ? 'Este equipo no está conectado'
                  : conexion === 'conectando'
                    ? 'Conectando'
                    : 'Sin conexión'}
            </strong>
            <small>
              {problema ??
                (conectado
                  ? 'Comparte las mesas, imprime y envía a cocina, aunque no haya internet.'
                  : 'Revisa que la computadora donde está instalado esté encendida y en la misma red.')}
            </small>
          </div>
        </div>
        <form
          className="formulario"
          onSubmit={(evento) => {
            evento.preventDefault();
            void hacer(async () => {
              await enlace.usar(direccion);
              return true;
            });
          }}
        >
          <Campo
            nombre="Dirección de la computadora"
            valor={direccion}
            alCambiar={setDireccion}
            ejemplo="192.168.1.20"
          />
          <Boton
            type="submit"
            variante={conectado ? 'secundario' : 'principal'}
            grande
            ancho
            motivo={
              ocupado ? 'Conectando' : direccion.trim() === '' ? 'Escribe la dirección' : null
            }
          >
            Conectar
          </Boton>
        </form>
        {conectado && impresoras.length > 0 && (
          <section>
            <h3>Impresoras</h3>
            <ul className="lista-simple">
              {impresoras.map(({ id, nombre, estado }) => (
                <li key={id}>
                  <Printer size={18} aria-hidden />
                  <span>
                    {nombre}
                    <small>{ESTADOS[estado] ?? 'Sin probar'}</small>
                  </span>
                  <Boton
                    motivo={ocupado ? 'Imprimiendo' : null}
                    onClick={() => {
                      void hacer(async () => {
                        await enlace.imprimir(persona.id, { tipo: 'prueba', impresoraId: id });
                        return true;
                      }).then((hecho) => {
                        if (hecho) avisar('bien', `Prueba enviada a ${nombre}.`);
                      });
                    }}
                  >
                    Probar
                  </Boton>
                </li>
              ))}
            </ul>
          </section>
        )}
        {conectado && equipo?.modo !== 'cocina' && paraComprobantes.length > 1 && (
          <section>
            <h3>Cuentas y comprobantes salen en</h3>
            <div className="grupo">
              {paraComprobantes.map(({ id, nombre }) => (
                <button
                  key={id}
                  type="button"
                  className="opcion"
                  aria-pressed={id === actual?.id}
                  onClick={() => {
                    setElegida(id);
                    void enlace.elegirImpresora(id);
                  }}
                >
                  <span>{nombre}</span>
                </button>
              ))}
            </div>
          </section>
        )}
      </div>
    </Hoja>
  );
}

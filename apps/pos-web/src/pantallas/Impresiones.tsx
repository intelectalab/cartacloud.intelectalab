import { Printer, PrinterCheck } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Vacio } from '../componentes/Vacio';
import { useHacer, useNodo, usePersona, useTienda } from '../estado/contexto';

export function Impresiones({ alCerrar }: { alCerrar: () => void }) {
  const { enlace } = useTienda();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const { trabajos, impresoras } = useNodo();
  const [moviendo, setMoviendo] = useState<string | null>(null);
  const motivo = ocupado ? 'Imprimiendo' : null;
  const intentar = (trabajoId: string, como: Parameters<typeof enlace.reintentar>[2]) => {
    setMoviendo(null);
    void hacer(() => enlace.reintentar(persona.id, trabajoId, como));
  };
  return (
    <Hoja titulo="Impresiones por resolver" alCerrar={alCerrar}>
      {trabajos.length === 0 && <Vacio icono={PrinterCheck} titulo="Todo está impreso" />}
      <div className="estado">
        {trabajos.map(({ trabajoId, titulo, impresora, impresoraId, estado, detalle }) => {
          const incierto = estado === 'incierto';
          const otras = impresoras.filter(({ id }) => id !== impresoraId);
          return (
            <section key={trabajoId}>
              <h3>{titulo}</h3>
              <p className="tenue">
                {incierto
                  ? `No sabemos si salió en ${impresora}. Revisa el papel.`
                  : `No salió en ${impresora}. ${detalle ?? 'Revisa que esté encendida y con papel.'}`}
              </p>
              {moviendo === trabajoId ? (
                <div className="grupo">
                  {otras.map(({ id, nombre }) => (
                    <Boton
                      key={id}
                      icono={Printer}
                      motivo={motivo}
                      onClick={() => {
                        intentar(trabajoId, { impresoraId: id, noSalio: incierto });
                      }}
                    >
                      {nombre}
                    </Boton>
                  ))}
                </div>
              ) : (
                <div className="fila">
                  {incierto && (
                    <Boton
                      motivo={motivo}
                      onClick={() => {
                        intentar(trabajoId, { yaSalio: true });
                      }}
                    >
                      Sí salió
                    </Boton>
                  )}
                  <Boton
                    variante="principal"
                    motivo={motivo}
                    onClick={() => {
                      intentar(trabajoId, { noSalio: incierto });
                    }}
                  >
                    {incierto ? 'No salió, imprimir' : 'Reintentar'}
                  </Boton>
                  {otras.length > 0 && (
                    <Boton
                      onClick={() => {
                        setMoviendo(trabajoId);
                      }}
                    >
                      Imprimir en otra
                    </Boton>
                  )}
                </div>
              )}
            </section>
          );
        })}
      </div>
    </Hoja>
  );
}

import { BookOpen, Send } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { useConFiltros } from '../estructura/filtros';
import { puedeVer, useSesion } from '../estructura/sesion';
import { fechaCorta } from '../util/formato';
import type { EstadoDeCartaMaestra } from './tipos';

export function CartaMaestra() {
  const consulta = useConsulta<EstadoDeCartaMaestra>('cartaMaestra');
  const sesion = useSesion();
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [confirmar, setConfirmar] = useState(false);
  const publicar = async () => {
    setConfirmar(false);
    if ((await enviar('crear', RUTAS.cartaMaestra.ruta, undefined)) === null) return;
    avisar('bien', 'La carta quedó publicada para tus franquicias.');
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="La carta de tu marca aparecerá aquí">
      {({ hay_cambios, publicada }) => (
        <>
          <AvisoDeProblema problema={problema} />
          <Vacio
            icono={BookOpen}
            titulo={
              publicada === null
                ? 'Todavía no publicas tu carta'
                : `Carta N.º ${String(publicada.numero)}, publicada el ${fechaCorta(publicada.publicada_en)}`
            }
            explica="Tus franquicias reciben categorías, platos, opciones y precios generales. Nunca recetas ni costos. Los combos todavía no se incluyen."
            accion={
              <div className="fila-de-botones">
                {puedeVer(sesion, 'carta.platos') && (
                  <Link className="boton boton-secundario" to={conFiltros('/carta/platos')}>
                    Ir a la carta
                  </Link>
                )}
                <Boton
                  icono={Send}
                  variante="principal"
                  motivo={
                    enviando
                      ? 'Publicando'
                      : hay_cambios
                        ? null
                        : 'Tu carta no cambió desde la última vez'
                  }
                  onClick={() => {
                    setConfirmar(true);
                  }}
                >
                  Publicar carta
                </Boton>
              </div>
            }
          >
            {publicada === null
              ? 'Publícala para que tus franquicias vendan los mismos platos.'
              : `Tiene ${String(publicada.platos)} platos en ${String(publicada.categorias)} categorías. ${
                  hay_cambios ? 'Hiciste cambios que todavía no ven.' : 'Está al día.'
                }`}
          </Vacio>
          {confirmar && (
            <Confirmacion
              titulo="Publicar la carta"
              aceptar="Publicar"
              alCancelar={() => {
                setConfirmar(false);
              }}
              alAceptar={() => {
                void publicar();
              }}
            >
              <p>Cada franquicia verá qué cambia y decidirá cuándo adoptarla.</p>
            </Confirmacion>
          )}
        </>
      )}
    </SegunConsulta>
  );
}

import { ArrowRight, ChevronDown, Search, SearchX } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { Guia } from '../ayuda/Guia';
import { coincideGuia, GUIAS } from '../ayuda/guias';
import { Boton } from '../componentes/Boton';
import { Vacio } from '../componentes/Estados';
import { useConFiltros } from '../estructura/filtros';
import { PANTALLAS, porGrupo, type IdDePantalla } from '../estructura/pantallas';
import { puedeVer, useSesion } from '../estructura/sesion';
import { useMarca } from '../marca/contexto';
import { conVocabulario } from '../marca/vocabulario';

export function Autoayuda() {
  const sesion = useSesion();
  const { marca } = useMarca();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [busqueda, setBusqueda] = useState('');
  const [abierta, setAbierta] = useState<IdDePantalla | null>(null);
  const halladas = PANTALLAS.filter(
    ({ id, nombre }) =>
      puedeVer(sesion, id) && coincideGuia(nombre, GUIAS[id], busqueda, marca.trato),
  );
  return (
    <div className="autoayuda">
      <label className="buscador buscador-grande">
        <Search size={20} aria-hidden />
        <input
          type="text"
          aria-label="Buscar en la ayuda"
          placeholder="¿Qué necesitas hacer?"
          value={busqueda}
          onChange={(evento) => {
            setBusqueda(evento.target.value);
          }}
        />
      </label>
      <p className="solo-lector" role="status">{`${String(halladas.length)} guías`}</p>
      {halladas.length === 0 && (
        <section className="tarjeta">
          <Vacio icono={SearchX} titulo="Ninguna guía coincide">
            Prueba con otra palabra.
          </Vacio>
        </section>
      )}
      {porGrupo(halladas).map(([grupo, pantallas]) => (
        <section key={grupo}>
          <h2>{grupo}</h2>
          <div className="tarjeta guias">
            {pantallas.map(({ id, ruta, nombre, icono: Icono }) => (
              <article key={id}>
                <h3>
                  <button
                    type="button"
                    aria-expanded={abierta === id}
                    aria-controls={`guia-${id}`}
                    onClick={() => {
                      setAbierta(abierta === id ? null : id);
                    }}
                  >
                    <Icono size={19} aria-hidden />
                    <span>
                      {nombre}
                      <small>{conVocabulario(GUIAS[id].proposito, marca.trato)}</small>
                    </span>
                    <ChevronDown size={18} aria-hidden />
                  </button>
                </h3>
                {abierta === id && (
                  <div id={`guia-${id}`} className="guia-abierta">
                    <Guia guia={GUIAS[id]} />
                    <Boton
                      icono={ArrowRight}
                      variante="principal"
                      onClick={() => {
                        void navegar(conFiltros(ruta));
                      }}
                    >
                      Ir a esta pantalla
                    </Boton>
                  </div>
                )}
              </article>
            ))}
          </div>
        </section>
      ))}
    </div>
  );
}

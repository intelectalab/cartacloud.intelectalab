import { Printer, QrCode, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { CodigoQr } from '../acceso/CodigoQr';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Volver } from '../estructura/Volver';
import { useMarca } from '../marca/contexto';
import { MARCA_DE_FABRICA } from '../marca/marca';
import { ElegirLocal } from '../personal/ElegirLocal';
import type { Enlace, Enlaces } from './tipos';

const PARA_QUE = {
  local: { titulo: 'Carta del local', texto: 'Para la entrada, tus redes o tus volantes.' },
  autopedido: { titulo: 'Tablet de autopedido', texto: 'Ábrelo en la tablet de tu local.' },
  listos: { titulo: 'Pantalla de pedidos listos', texto: 'Ábrelo en el televisor del local.' },
};
const nombreDe = ({ tipo, mesa }: Enlace) =>
  tipo === 'mesa' ? `Mesa ${String(mesa)}` : PARA_QUE[tipo].titulo;

function Codigo({ enlace, alRenovar }: { enlace: Enlace; alRenovar: () => void }) {
  return (
    <li>
      <CodigoQr texto={enlace.direccion} nombre={`Código QR de ${nombreDe(enlace)}`} />
      <div>
        <h3>{nombreDe(enlace)}</h3>
        <p>{enlace.tipo === 'mesa' ? enlace.ambiente : PARA_QUE[enlace.tipo].texto}</p>
        <ParaCopiar nombre={`Enlace de ${nombreDe(enlace)}`} texto={enlace.direccion} />
        <Boton icono={RotateCcw} variante="tenue" onClick={alRenovar}>
          Cambiar código
        </Boton>
      </div>
    </li>
  );
}

function Lista({
  datos,
  local,
  recargar,
}: {
  datos: Enlaces;
  local: string;
  recargar: () => void;
}) {
  const [renovando, setRenovando] = useState<Enlace | null>(null);
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const { enviar, enviando } = useEnvio();
  const faltan = datos.enlaces.length === 0 || datos.mesas_sin_codigo > 0;
  const crear = async () => {
    const hecho = await enviar(
      'crear',
      RUTAS.enlacesPublicos.ruta,
      { local_id: Number(local) },
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) return;
    avisar('bien', 'Tus códigos están listos.');
    recargar();
  };
  const botonDeCrear = (
    <Boton
      icono={QrCode}
      variante="principal"
      motivo={enviando ? 'Creando' : null}
      onClick={() => {
        void crear();
      }}
    >
      {datos.enlaces.length === 0 ? 'Crear códigos' : 'Crear los que faltan'}
    </Boton>
  );
  if (datos.enlaces.length === 0) {
    return (
      <Vacio icono={QrCode} titulo="Crea los códigos de tu local" accion={botonDeCrear}>
        Uno para el local y uno para cada mesa.
      </Vacio>
    );
  }
  return (
    <>
      {!datos.carta_publica && (
        <p className="nota-al-pie">
          Tu carta está apagada: los códigos no abrirán hasta que la enciendas en Carta y pedidos.
        </p>
      )}
      <div className="acciones-varias">
        {faltan && botonDeCrear}
        <Boton
          icono={Printer}
          onClick={() => {
            void navegar(conFiltros('/configuracion/codigos-qr/imprimir'));
          }}
        >
          Imprimir
        </Boton>
      </div>
      <ul className="codigos">
        {datos.enlaces.map((enlace) => (
          <Codigo
            key={enlace.id}
            enlace={enlace}
            alRenovar={() => {
              setRenovando(enlace);
            }}
          />
        ))}
      </ul>
      {renovando && (
        <ConfirmarConMotivo
          titulo={`Cambiar el código de ${nombreDe(renovando)}`}
          aceptar="Cambiar código"
          ruta={`${RUTAS.enlacesPublicos.ruta}/${String(renovando.id)}/renovacion`}
          alCerrar={() => {
            setRenovando(null);
          }}
          alTerminar={() => {
            setRenovando(null);
            avisar('bien', 'El código cambió. Imprime el nuevo.');
            recargar();
          }}
        >
          El código impreso dejará de funcionar.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

function Codigos({ local }: { local: string }) {
  const consulta = useConsulta<Enlaces>('enlacesPublicos', { local_id: local });
  return (
    <SegunConsulta consulta={consulta} icono={QrCode} espera="Tus códigos aparecerán aquí">
      {(datos) => (
        <Lista
          datos={datos}
          local={local}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

export function CodigosQr() {
  const { local } = useFiltros();
  return (
    <Tarjeta
      titulo="Códigos QR"
      explica="Cada código abre la carta de este local. El de una mesa también dice qué mesa pide."
    >
      {local === null ? <ElegirLocal para="ver sus códigos" /> : <Codigos local={local} />}
    </Tarjeta>
  );
}

function Hojas({ local }: { local: string }) {
  const { marca } = useMarca();
  const { locales } = useSesion();
  const consulta = useConsulta<Enlaces>('enlacesPublicos', { local_id: local });
  return (
    <SegunConsulta consulta={consulta} icono={QrCode} espera="Tus códigos aparecerán aquí">
      {({ empresa, enlaces }) => (
        <>
          <div className="hoja-acciones">
            <Boton
              icono={Printer}
              variante="principal"
              onClick={() => {
                window.print();
              }}
            >
              Imprimir o guardar en PDF
            </Boton>
          </div>
          <article className="hoja" aria-label="Códigos para imprimir">
            <ul className="placas">
              {enlaces
                .filter(({ tipo }) => tipo === 'local' || tipo === 'mesa')
                .map((enlace) => (
                  <li key={enlace.id}>
                    <strong>
                      {marca.nombre === MARCA_DE_FABRICA.nombre ? empresa : marca.nombre}
                    </strong>
                    <CodigoQr
                      texto={enlace.direccion}
                      nombre={`Código QR de ${nombreDe(enlace)}`}
                    />
                    <p>Escanea y mira la carta</p>
                    <span>
                      {enlace.tipo === 'mesa'
                        ? nombreDe(enlace)
                        : locales.find(({ id }) => id === local)?.nombre}
                    </span>
                  </li>
                ))}
            </ul>
          </article>
        </>
      )}
    </SegunConsulta>
  );
}

export function CodigosParaImprimir() {
  const { local } = useFiltros();
  return (
    <Volver destino="/configuracion/codigos-qr" nombre="Códigos QR">
      {local === null ? <ElegirLocal para="imprimir sus códigos" /> : <Hojas local={local} />}
    </Volver>
  );
}

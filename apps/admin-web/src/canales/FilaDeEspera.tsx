import { BellRing, DoorOpen, LogOut, Plus, Users } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { Barras } from '../graficos/Barras';
import { PasosDeEstado } from './PasosDeEstado';
import { minutos, momento, type Espera } from './tipos';

const CAMPOS: DefinicionDeCampo[] = [
  { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true, maximo: 80 },
  {
    clave: 'personas',
    etiqueta: 'Personas',
    tipo: 'entero',
    minimo: 1,
    maximo: 100,
    obligatorio: true,
    mitad: true,
  },
  { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'texto', maximo: 20, mitad: true },
];
const RESULTADOS = { sentado: 'Se sentó', se_fue: 'Se fue', cancelo: 'Canceló' };

export function FilaDeEspera({ local }: { local: string }) {
  const consulta = useConsulta<{ datos: Espera[] }>('filaDeEspera', { local_id: local });
  const [agregando, setAgregando] = useState(false);
  const cerrar = () => {
    setAgregando(false);
  };
  return (
    <>
      <TablaCompleta<Espera>
        nombre="la fila"
        consulta={consulta}
        filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
        icono={Users}
        vacia="Ahora no hay nadie esperando"
        claveDe={({ id }) => id}
        destinoDe={({ id }) => `/canales/fila/${id}`}
        columnas={[
          { id: 'posicion', titulo: 'Lugar', numerica: true, valor: ({ posicion }) => posicion },
          { id: 'nombre', titulo: 'Nombre', valor: ({ nombre }) => nombre },
          { id: 'personas', titulo: 'Personas', numerica: true, valor: ({ personas }) => personas },
          { id: 'llego', titulo: 'Desde', valor: ({ registrado_en }) => momento(registrado_en) },
          {
            id: 'estimado',
            titulo: 'Espera aproximada',
            valor: ({ estimado_min }) => minutos(estimado_min),
          },
          {
            id: 'avisado',
            titulo: 'Aviso',
            valor: ({ avisado_en }) => (avisado_en === null ? 'Falta avisar' : 'Avisado'),
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setAgregando(true);
            }}
          >
            Agregar a la fila
          </Boton>
        }
      />
      {agregando && (
        <FormularioCorto
          titulo="Agregar a la fila"
          campos={CAMPOS}
          ruta={RUTAS.filaDeEspera.ruta}
          hecho="Ya está en la fila."
          cuerpoDe={(datos) => ({ ...datos, local_id: Number(local) })}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </>
  );
}

function Ficha({ espera, recargar }: { espera: Espera; recargar: () => void }) {
  const ruta = `${RUTAS.filaDeEspera.ruta}/${espera.id}`;
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const llamar = async () => {
    const hecho = await enviar('crear', `${ruta}/aviso`, {}, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', 'Su enlace ya dice que la mesa está lista.');
    recargar();
  };
  const estado =
    espera.resultado !== null
      ? RESULTADOS[espera.resultado]
      : espera.avisado_en !== null
        ? 'Avisado'
        : 'Esperando';
  return (
    <>
      <Detalle
        titulo={espera.nombre}
        estado={estado}
        datos={[
          { nombre: 'Personas', valor: String(espera.personas) },
          ...(espera.posicion === null
            ? []
            : [{ nombre: 'Lugar', valor: String(espera.posicion) }]),
          { nombre: 'Desde', valor: momento(espera.registrado_en) },
          { nombre: 'Espera aproximada', valor: minutos(espera.estimado_min) },
          { nombre: 'Teléfono', valor: espera.telefono ?? 'Sin teléfono' },
        ]}
      >
        {espera.resultado === null && (
          <div className="acciones-varias">
            {espera.avisado_en === null && (
              <Boton
                icono={BellRing}
                motivo={enviando ? 'Guardando' : null}
                onClick={() => {
                  void llamar();
                }}
              >
                Avisar que hay mesa
              </Boton>
            )}
            <PasosDeEstado
              ruta={`${ruta}/resultado`}
              campo="resultado"
              siguientes={['sentado', 'se_fue'] as const}
              pasos={{
                sentado: { texto: 'Ya se sentó', icono: DoorOpen, hecho: 'Salió de la fila.' },
                se_fue: { texto: 'Se fue', icono: LogOut, hecho: 'Anotamos que se fue.' },
              }}
              recargar={recargar}
            />
          </div>
        )}
      </Detalle>
      {espera.enlace !== null && espera.resultado === null && (
        <Tarjeta
          titulo="Enlace de su lugar"
          explica="Ahí ve cuánto falta y si su mesa ya está lista."
        >
          <ParaCopiar nombre="Enlace de su lugar" texto={espera.enlace} />
        </Tarjeta>
      )}
    </>
  );
}

export function DetalleDeEspera() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Espera>('filaDeEspera', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(espera) => (
        <Ficha
          espera={espera}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

interface Tramo {
  clave: number;
  grupos: number;
  se_fueron: number;
}

interface Reporte {
  grupos: number;
  sentados: number;
  se_fueron: number;
  personas_que_se_fueron: number;
  espera_media_min: number | null;
  espera_de_quienes_se_fueron_min: number | null;
  por_hora: Tramo[];
  por_tamano: Tramo[];
}

const TAMANOS = ['1 a 2 personas', '3 a 4 personas', '5 a 6 personas', '7 o más personas'];
const barrasDe = (tramos: readonly Tramo[], nombreDe: (clave: number) => string) =>
  tramos.map(({ clave, grupos, se_fueron }) => ({
    nombre: nombreDe(clave),
    valor: se_fueron,
    texto: String(se_fueron),
    detalle: `Se fueron ${String(se_fueron)} de ${String(grupos)}`,
  }));

export function QuienesSeFueron({
  local,
  desde,
  hasta,
}: {
  local: string;
  desde: string;
  hasta: string;
}) {
  const consulta = useConsulta<Reporte>('reporteDeLaFila', { local_id: local, desde, hasta });
  return (
    <SegunConsulta consulta={consulta} icono={Users} espera="Aquí verás quiénes no esperaron">
      {(datos) =>
        datos.grupos === 0 ? (
          <Vacio icono={Users} titulo="Nadie hizo fila en estas fechas" />
        ) : (
          <>
            <dl className="datos">
              <div>
                <dt>Grupos en la fila</dt>
                <dd>{datos.grupos}</dd>
              </div>
              <div>
                <dt>Se sentaron</dt>
                <dd>{datos.sentados}</dd>
              </div>
              <div>
                <dt>Se fueron</dt>
                <dd>
                  {datos.se_fueron} ({datos.personas_que_se_fueron} personas)
                </dd>
              </div>
              <div>
                <dt>Espera de quienes se sentaron</dt>
                <dd>{minutos(datos.espera_media_min)}</dd>
              </div>
              <div>
                <dt>Espera de quienes se fueron</dt>
                <dd>{minutos(datos.espera_de_quienes_se_fueron_min)}</dd>
              </div>
            </dl>
            <h3>A qué hora se van</h3>
            <Barras
              nombre="Grupos que se fueron por hora"
              barras={barrasDe(datos.por_hora, (hora) => `${String(hora).padStart(2, '0')}:00`)}
            />
            <h3>De qué tamaño son</h3>
            <Barras
              nombre="Grupos que se fueron por tamaño"
              barras={barrasDe(datos.por_tamano, (tamano) => TAMANOS[tamano] ?? '')}
            />
          </>
        )
      }
    </SegunConsulta>
  );
}

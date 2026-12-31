import { useConsulta, useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta } from '@panel/util/formato';
import { BellRing, RefreshCw } from 'lucide-react';
import { useState } from 'react';

interface Alerta {
  id: number;
  empresa_id: number;
  empresa: string;
  local: string | null;
  ultimo_dia: string | null;
  detectada_en: string;
  atendida_en: string | null;
  atendida_por: string | null;
  nota: string | null;
}

const SITUACIONES = [
  { valor: 'pendiente', nombre: 'Por atender' },
  { valor: 'atendida', nombre: 'Atendida' },
];
const situacion = ({ atendida_en: atendida }: Alerta) =>
  atendida === null ? 'pendiente' : 'atendida';

export function Alertas() {
  const consulta = useConsulta<{ datos: Alerta[] }>('alertas');
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [elegida, setElegida] = useState<Alerta | null>(null);
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  const revisar = async () => {
    const hecho = await enviar('crear', `${RUTAS.alertas.ruta}/revision`, {}, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    const { nuevas } = hecho.respuesta as { nuevas: number };
    avisar('bien', nuevas === 0 ? 'No hay alertas nuevas' : `Alertas nuevas: ${String(nuevas)}`);
    recargar();
  };
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <TablaCompleta<Alerta>
          nombre="Alertas"
          consulta={consulta}
          filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
          vacia="Ningún local dejó de facturar"
          icono={BellRing}
          claveDe={({ id }) => String(id)}
          destinoDe={({ empresa_id: empresa }) => `/restaurantes/${String(empresa)}`}
          accionPrincipal={
            <Boton
              icono={RefreshCw}
              motivo={enviando ? 'Revisando los locales' : null}
              onClick={() => {
                void revisar();
              }}
            >
              Revisar ahora
            </Boton>
          }
          accionesDe={(alerta) =>
            alerta.atendida_en === null
              ? [
                  {
                    tipo: 'editar',
                    nombre: `Atender ${alerta.local ?? alerta.empresa}`,
                    alUsar: () => {
                      setElegida(alerta);
                    },
                  },
                ]
              : []
          }
          filtros={[
            {
              id: 'situacion',
              nombre: 'Situación',
              opciones: SITUACIONES,
              cumple: (alerta, valor) => situacion(alerta) === valor,
            },
          ]}
          columnas={[
            { id: 'empresa', titulo: 'Restaurante', valor: ({ empresa }) => empresa },
            { id: 'local', titulo: 'Local', valor: ({ local }) => local },
            {
              id: 'ultimo',
              titulo: 'Último día que facturó',
              valor: ({ ultimo_dia: dia }) => dia,
              celda: ({ ultimo_dia: dia }) => (dia === null ? 'Nunca' : fechaCorta(dia)),
            },
            {
              id: 'situacion',
              titulo: 'Situación',
              valor: (alerta) =>
                SITUACIONES.find(({ valor }) => valor === situacion(alerta))?.nombre ?? null,
              celda: (alerta) => (
                <span
                  className={`insignia insignia-${alerta.atendida_en === null ? 'atencion' : 'bien'}`}
                >
                  {alerta.atendida_en === null
                    ? 'Por atender'
                    : `Atendió ${alerta.atendida_por ?? 'el equipo'}`}
                </span>
              ),
            },
            { id: 'nota', titulo: 'Nota', valor: ({ nota }) => nota },
          ]}
        />
      </div>
      {elegida !== null && (
        <FormularioCorto
          titulo={`Atender ${elegida.local ?? elegida.empresa}`}
          campos={[
            {
              clave: 'nota',
              etiqueta: 'Qué pasó',
              tipo: 'parrafo',
              obligatorio: true,
              maximo: 500,
              ayuda: 'No volverá a avisar por este mismo motivo.',
            },
          ]}
          ruta={`${RUTAS.alertas.ruta}/${String(elegida.id)}/atencion`}
          hecho="La alerta quedó atendida"
          alCerrar={() => {
            setElegida(null);
          }}
          alTerminar={() => {
            setElegida(null);
            recargar();
          }}
        />
      )}
    </section>
  );
}

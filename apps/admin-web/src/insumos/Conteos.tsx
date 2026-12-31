import { ClipboardCheck } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useConFiltros } from '../estructura/filtros';
import { fechaCorta } from '../util/formato';
import { ESTADOS_DE_CONTEO, type Conteo } from './tipos';

export const pasoDe = ({ cerrado_en, declarado_en }: Conteo): string =>
  cerrado_en !== null ? 'Cerrado' : declarado_en !== null ? 'Por revisar' : 'Contando';

export function Conteos({ local }: { local: string }) {
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const empezar = async () => {
    const hecho = await enviar(
      'crear',
      RUTAS.conteos.ruta,
      { local_id: Number(local) },
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) return;
    void navegar(conFiltros(`/insumos/conteos/${String((hecho.respuesta as Conteo).id)}`));
  };
  return (
    <TablaPorCursor<Conteo>
      key={local}
      nombre="conteos"
      ruta="conteos"
      parametros={{ local_id: local }}
      sinBusqueda="Del más reciente al más antiguo"
      icono={ClipboardCheck}
      vacia="Todavía no contaste el stock de este local"
      claveDe={({ id }) => String(id)}
      destinoDe={({ id }) => `/insumos/conteos/${String(id)}`}
      filtros={[{ id: 'estado', nombre: 'Estado', opciones: ESTADOS_DE_CONTEO }]}
      columnas={[
        { id: 'fecha', titulo: 'Empezó', valor: ({ iniciado_en }) => fechaCorta(iniciado_en) },
        { id: 'quien', titulo: 'Lo empezó', valor: ({ iniciado_por }) => iniciado_por },
        { id: 'estado', titulo: 'Estado', valor: pasoDe },
        {
          id: 'cierre',
          titulo: 'Cerró',
          valor: ({ cerrado_en }) => (cerrado_en === null ? null : fechaCorta(cerrado_en)),
        },
      ]}
      accionPrincipal={
        <Boton
          icono={ClipboardCheck}
          variante="principal"
          motivo={enviando ? 'Empezando' : null}
          onClick={() => {
            void empezar();
          }}
        >
          Empezar conteo
        </Boton>
      }
    />
  );
}

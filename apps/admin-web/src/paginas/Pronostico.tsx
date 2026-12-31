import { Pestanas } from '../componentes/Pestanas';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { ElegirLocal } from '../personal/ElegirLocal';
import { FueraDeLoHabitual } from '../pronostico/FueraDeLoHabitual';
import { ProximosDias } from '../pronostico/ProximosDias';
import { ResumenDiario } from '../pronostico/ResumenDiario';

export function Pronostico() {
  const { local } = useFiltros();
  const { capacidadesDeEmpresa, todaLaEmpresa } = useSesion();
  const conResumen = todaLaEmpresa && capacidadesDeEmpresa.has('reporte.financiero');
  return (
    <Pestanas
      nombre="Pronóstico"
      pestanas={[
        {
          id: 'dias',
          nombre: 'Próximos días',
          contenido:
            local === null ? (
              <ElegirLocal para="ver su venta esperada" />
            ) : (
              <ProximosDias key={local} local={local} />
            ),
        },
        {
          id: 'habitual',
          nombre: 'Fuera de lo habitual',
          contenido:
            local === null ? (
              <ElegirLocal para="revisar sus cifras" />
            ) : (
              <FueraDeLoHabitual key={local} local={local} />
            ),
        },
        ...(conResumen
          ? [{ id: 'resumen', nombre: 'Resumen del día', contenido: <ResumenDiario /> }]
          : []),
      ]}
    />
  );
}

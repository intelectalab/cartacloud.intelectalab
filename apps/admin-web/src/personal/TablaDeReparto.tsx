import { numero, porcentaje, soles } from '../util/formato';
import type { LineaDeReparto, Regla } from './tipos';

export function TablaDeReparto({
  lineas,
  regla,
}: {
  lineas: readonly LineaDeReparto[];
  regla: Regla;
}) {
  const conFactor = regla === 'horas_ponderadas';
  return (
    <div className="tabla-marco tabla-de-reparto">
      <table>
        <thead>
          <tr>
            <th scope="col">Persona</th>
            <th scope="col">Puesto</th>
            <th scope="col" className="numero">
              Horas
            </th>
            {conFactor && (
              <th scope="col" className="numero">
                Peso
              </th>
            )}
            <th scope="col" className="numero">
              Le toca
            </th>
          </tr>
        </thead>
        <tbody>
          {lineas.map(({ usuario_id, nombre, puesto, horas_mil, factor_bp, monto_cent }) => (
            <tr key={usuario_id}>
              <td data-titulo="Persona">{nombre}</td>
              <td data-titulo="Puesto">{puesto ?? 'Sin puesto'}</td>
              <td data-titulo="Horas" className="numero">
                {numero(horas_mil)}
              </td>
              {conFactor && (
                <td data-titulo="Peso" className="numero">
                  {porcentaje(factor_bp)}
                </td>
              )}
              <td data-titulo="Le toca" className="numero">
                {soles(monto_cent)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

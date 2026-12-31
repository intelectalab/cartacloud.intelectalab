import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta, soles } from '../util/formato';
import { Diferencia } from './Diferencia';
import { FORMAS, type TurnoCompleto } from './tipos';

export function DetalleDeTurno() {
  const { id = '' } = useParams();
  const consulta = useConsulta<TurnoCompleto>('turnosDeCaja', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="El turno aparecerá aquí">
      {(turno) => (
        <>
          <Detalle
            titulo={`${turno.caja} · ${fechaCorta(turno.dia_operativo)}`}
            estado={turno.estado === 'abierto' ? 'Abierto' : 'Cerrado'}
            datos={[
              { nombre: 'Local', valor: turno.local },
              { nombre: 'Lo abrió', valor: `${turno.abrio}, ${fechaCorta(turno.abierto_en)}` },
              { nombre: 'Fondo inicial', valor: soles(turno.fondo_cent) },
              ...(turno.cerrado_en === null
                ? []
                : [
                    {
                      nombre: 'Lo cerró',
                      valor: `${turno.cerro ?? 'Sin dato'}, ${fechaCorta(turno.cerrado_en)}`,
                    },
                    {
                      nombre: 'Diferencia',
                      valor: <Diferencia centimos={turno.diferencia_cent} />,
                    },
                  ]),
              ...(turno.autorizo === null
                ? []
                : [{ nombre: 'Lo autorizó', valor: turno.autorizo }]),
            ]}
          />
          {turno.declaraciones.map(({ numero, declarado_en, declaro, autorizo, por_forma }) => (
            <Tarjeta
              key={numero}
              titulo={numero === 1 ? 'Conteo de caja' : `Conteo ${String(numero)}`}
              accion={
                <small>
                  {declaro ?? 'Sin dato'}, {fechaCorta(declarado_en)}
                  {autorizo !== null && `. Autorizó ${autorizo}`}
                </small>
              }
            >
              <div className="tabla-marco">
                <table>
                  <thead>
                    <tr>
                      <th scope="col">Forma de pago</th>
                      {['Esperado', 'Contado', 'Diferencia'].map((titulo) => (
                        <th key={titulo} scope="col" className="numero">
                          {titulo}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {por_forma.map((linea) => (
                      <tr key={linea.forma_pago}>
                        <td data-titulo="Forma de pago">{FORMAS[linea.forma_pago] ?? 'Otra'}</td>
                        <td data-titulo="Esperado" className="numero">
                          {soles(linea.esperado_cent)}
                        </td>
                        <td data-titulo="Contado" className="numero">
                          {soles(linea.declarado_cent)}
                        </td>
                        <td data-titulo="Diferencia" className="numero">
                          <Diferencia centimos={linea.diferencia_cent} />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Tarjeta>
          ))}
          <Tarjeta titulo="Entradas y salidas de dinero">
            {turno.movimientos.length === 0 ? (
              <Vacio titulo="No hubo movimientos en este turno" />
            ) : (
              <ul className="renglones">
                {turno.movimientos.map(
                  ({ id: suyo, tipo, monto_cent, causa, persona, ocurrido_en }) => (
                    <li key={suyo}>
                      <span className="recortado">
                        {causa}
                        <small>
                          {persona}, {fechaCorta(ocurrido_en)}
                        </small>
                      </span>
                      <span className="renglon-valor">
                        {tipo === 'apertura_cajon'
                          ? 'Abrió el cajón'
                          : `${tipo === 'ingreso' ? 'Entró' : 'Salió'} ${soles(monto_cent)}`}
                      </span>
                    </li>
                  ),
                )}
              </ul>
            )}
          </Tarjeta>
        </>
      )}
    </SegunConsulta>
  );
}

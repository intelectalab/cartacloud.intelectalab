import { useConsulta } from '@panel/api/contexto';
import { Boton } from '@panel/componentes/Boton';
import { SegunConsulta } from '@panel/componentes/Estados';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { Informacion } from '@panel/componentes/Informacion';
import { hoyEnLima, nombreDelMes, sumarMeses } from '@panel/util/fechas';
import { soles } from '@panel/util/formato';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

interface DelMes {
  locales_activos: number;
  ingreso_mensual_cent: number;
  empresas_sin_mensualidad: number;
  locales_que_se_fueron: number;
  dias_de_puesta_en_marcha: number | null;
  locales_con_costeo: number;
  comprobantes_rechazados: number;
}

const entero = (valor: number | null) => (valor === null ? 'Sin datos' : String(valor));

const FILAS: { nombre: string; explica: string; valor: (mes: DelMes) => string }[] = [
  {
    nombre: 'Locales activos',
    explica: 'Emitieron al menos una boleta o factura en el mes.',
    valor: (mes) => entero(mes.locales_activos),
  },
  {
    nombre: 'Ingreso mensual',
    explica: 'Suma de las mensualidades acordadas con los restaurantes activos o en gracia.',
    valor: (mes) => soles(mes.ingreso_mensual_cent),
  },
  {
    nombre: 'Locales que se fueron',
    explica: 'Locales de los restaurantes que se dieron de baja en el mes.',
    valor: (mes) => entero(mes.locales_que_se_fueron),
  },
  {
    nombre: 'Días de puesta en marcha',
    explica: 'Promedio desde la firma hasta el primer cierre de caja.',
    valor: (mes) => entero(mes.dias_de_puesta_en_marcha),
  },
  {
    nombre: 'Locales que usan el costeo',
    explica: 'Vendieron platos con su costo calculado.',
    valor: (mes) => entero(mes.locales_con_costeo),
  },
  {
    nombre: 'Comprobantes rechazados',
    explica: 'Los que SUNAT rechazó en el mes.',
    valor: (mes) => entero(mes.comprobantes_rechazados),
  },
];

export function Numeros() {
  const actual = hoyEnLima().slice(0, 7);
  const [mes, setMes] = useState(actual);
  const consulta = useConsulta<{ actual: DelMes; anterior: DelMes }>('numeros', { mes });
  const mover = (cuanto: number) => () => {
    setMes(sumarMeses(mes, cuanto));
  };
  return (
    <Tarjeta
      titulo={nombreDelMes(mes)}
      accion={
        <>
          <Boton icono={ChevronLeft} nombre="Mes anterior" onClick={mover(-1)} />
          <Boton
            icono={ChevronRight}
            nombre="Mes siguiente"
            motivo={mes >= actual ? 'Es el mes en curso' : null}
            onClick={mover(1)}
          />
        </>
      }
    >
      <SegunConsulta consulta={consulta} espera="Los números del mes">
        {(datos) => (
          <>
            <div className="tabla-marco">
              <table>
                <thead>
                  <tr>
                    <th scope="col">Número</th>
                    <th scope="col" className="numero">
                      {nombreDelMes(mes)}
                    </th>
                    <th scope="col" className="numero">
                      {nombreDelMes(sumarMeses(mes, -1))}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {FILAS.map(({ nombre, explica, valor }) => (
                    <tr key={nombre}>
                      <td>
                        {nombre} <Informacion sobre={nombre}>{explica}</Informacion>
                      </td>
                      <td className="numero" data-titulo={nombreDelMes(mes)}>
                        {valor(datos.actual)}
                      </td>
                      <td className="numero" data-titulo={nombreDelMes(sumarMeses(mes, -1))}>
                        {valor(datos.anterior)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {datos.actual.empresas_sin_mensualidad > 0 && (
              <p className="nota-al-pie">
                Restaurantes que pagan y no tienen su mensualidad escrita:{' '}
                {datos.actual.empresas_sin_mensualidad}. No suman en el ingreso.
              </p>
            )}
          </>
        )}
      </SegunConsulta>
    </Tarjeta>
  );
}

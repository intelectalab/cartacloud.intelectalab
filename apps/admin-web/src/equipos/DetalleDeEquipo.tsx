import { History, KeyRound, ReceiptText, Snowflake, Unplug } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta } from '../util/formato';
import { CrearCodigo } from './CrearCodigo';
import { relojDesfasado, tipoDeSerie, ultimoNumero, type CajaCompleta } from './tipos';

function datosDe({ equipo, local, codigo_vence_en }: CajaCompleta) {
  if (equipo === null) {
    return [
      { nombre: 'Local', valor: local },
      { nombre: 'Equipo', valor: 'Sin equipo' },
      ...(codigo_vence_en === null
        ? []
        : [{ nombre: 'Código sin usar', valor: `Vence el ${fechaCorta(codigo_vence_en)}` }]),
    ];
  }
  return [
    { nombre: 'Local', valor: local },
    { nombre: 'Equipo', valor: equipo.nombre },
    { nombre: 'Atiende', valor: equipo.modo === 'mostrador' ? 'Mostrador' : 'Salón y caja' },
    { nombre: 'Activado', valor: fechaCorta(equipo.registrado_en) },
    {
      nombre: 'Última conexión',
      valor:
        equipo.ultimo_contacto === null
          ? 'Todavía no se conecta'
          : fechaCorta(equipo.ultimo_contacto),
    },
    ...(equipo.version_app === null ? [] : [{ nombre: 'Versión', valor: equipo.version_app }]),
    ...(relojDesfasado(equipo.desfase_ms)
      ? [{ nombre: 'Reloj', valor: 'Está desfasado: corrige la hora del equipo' }]
      : []),
  ];
}

function Ficha({ caja, recargar }: { caja: CajaCompleta; recargar: () => void }) {
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<'codigo' | 'revocar' | null>(null);
  const { equipo } = caja;
  return (
    <>
      <Detalle
        titulo={caja.caja}
        estado={equipo === null ? 'Sin equipo' : 'Con equipo'}
        datos={datosDe(caja)}
        acciones={
          equipo === null ? (
            <Boton
              icono={KeyRound}
              variante="principal"
              motivo={caja.activa ? null : 'La caja está archivada'}
              onClick={() => {
                setAbierto('codigo');
              }}
            >
              Activar equipo
            </Boton>
          ) : (
            <Boton
              icono={Unplug}
              onClick={() => {
                setAbierto('revocar');
              }}
            >
              Revocar equipo
            </Boton>
          )
        }
      />
      <div className="bloques">
        <Tarjeta
          titulo="Series"
          explica="Son solo de esta caja. Sus números no se repiten ni se reutilizan."
        >
          {caja.series.length === 0 ? (
            <Vacio icono={ReceiptText} titulo="Se asignan al activar el primer equipo" />
          ) : (
            <ul className="renglones">
              {caja.series.map(({ id, tipo, serie, ultimo_correlativo_recibido }) => (
                <li key={id}>
                  <span className="renglon-icono">
                    <ReceiptText size={19} aria-hidden />
                  </span>
                  <span>
                    {serie}
                    <small>{tipoDeSerie(tipo)}</small>
                  </span>
                  <span className="renglon-valor">{ultimoNumero(ultimo_correlativo_recibido)}</span>
                </li>
              ))}
            </ul>
          )}
        </Tarjeta>
        {caja.series_congeladas.length > 0 && (
          <Tarjeta
            titulo="Series retiradas"
            explica="Eran de un equipo revocado. No se vuelven a usar."
          >
            <ul className="renglones">
              {caja.series_congeladas.map((una) => (
                <li key={una.serie + una.tipo}>
                  <span className="renglon-icono">
                    <Snowflake size={19} aria-hidden />
                  </span>
                  <span className="recortado">
                    {una.serie}
                    <small>
                      {[
                        tipoDeSerie(una.tipo),
                        una.congelada_en === null ? null : fechaCorta(una.congelada_en),
                        una.congelada_motivo,
                      ]
                        .filter((parte) => parte !== null)
                        .join(', ')}
                    </small>
                  </span>
                  <span className="renglon-valor">
                    {ultimoNumero(una.ultimo_correlativo_recibido)}
                  </span>
                </li>
              ))}
            </ul>
          </Tarjeta>
        )}
        {caja.anteriores.length > 0 && (
          <Tarjeta titulo="Equipos anteriores">
            <ul className="renglones">
              {caja.anteriores.map((anterior) => (
                <li key={anterior.registrado_en}>
                  <span className="renglon-icono">
                    <History size={19} aria-hidden />
                  </span>
                  <span className="recortado">
                    {anterior.nombre}
                    <small>
                      {anterior.revocado_en !== null &&
                        `Hasta el ${fechaCorta(anterior.revocado_en)}`}
                      {anterior.revocado_motivo !== null && `. ${anterior.revocado_motivo}`}
                    </small>
                  </span>
                </li>
              ))}
            </ul>
          </Tarjeta>
        )}
      </div>
      {abierto === 'codigo' && (
        <CrearCodigo
          caja={caja}
          alCerrar={() => {
            setAbierto(null);
            recargar();
          }}
        />
      )}
      {abierto === 'revocar' && (
        <ConfirmarConMotivo
          titulo="Revocar este equipo"
          aceptar="Revocar"
          minimo={10}
          ruta={`${RUTAS.cajas.ruta}/${String(caja.caja_id)}/traspaso-forzado`}
          alCerrar={() => {
            setAbierto(null);
          }}
          alTerminar={() => {
            setAbierto(null);
            avisar('bien', 'El equipo quedó revocado.');
            recargar();
          }}
        >
          Hazlo si se perdió, se dañó o lo vas a cambiar. Ya no podrá vender y la caja recibirá
          series nuevas si llegó a usarse. Si tiene ventas sin subir, conéctalo a internet antes.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeEquipo() {
  const { id = '' } = useParams();
  const consulta = useConsulta<CajaCompleta>('equipos', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(caja) => (
        <Ficha
          caja={caja}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}

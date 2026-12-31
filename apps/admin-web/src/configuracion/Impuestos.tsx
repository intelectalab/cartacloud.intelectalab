import { Landmark, Plus } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { CampoDeFecha } from '../componentes/Calendario';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { hoyEnLima } from '../util/fechas';
import { fechaCorta, porcentaje, soles } from '../util/formato';

type Regimen = 'general' | 'restaurante_mype';

interface Tasas {
  regimen: Regimen | null;
  igv_tasa_bp: number | null;
  icbper_monto_cent: number | null;
  vigente_desde: string | null;
  vigente_hasta: string | null;
  regimenes: { regimen: Regimen; vigente_desde: string }[];
}

const REGIMENES: Record<Regimen, string> = {
  general: 'Régimen general',
  restaurante_mype: 'Restaurante MYPE, con tasa especial',
};

const CAMPOS: readonly DefinicionDeCampo[] = [
  {
    clave: 'regimen',
    etiqueta: 'Régimen',
    tipo: 'lista',
    obligatorio: true,
    opciones: Object.entries(REGIMENES).map(([valor, nombre]) => ({ valor, nombre })),
    ayuda: 'Tu contador confirma cuál te corresponde.',
  },
  {
    clave: 'vigente_desde',
    etiqueta: 'Rige desde',
    tipo: 'fecha',
    obligatorio: true,
    ayuda: 'No puede ser anterior a un comprobante ya emitido.',
  },
];

export function Impuestos() {
  const [fecha, setFecha] = useState(hoyEnLima);
  const [registrando, setRegistrando] = useState(false);
  const consulta = useConsulta<Tasas>('tasas', { fecha });
  return (
    <Tarjeta
      titulo="Impuestos"
      explica="La tasa depende de tu régimen y de la fecha de la venta. Elige una fecha para consultarla."
      accion={
        <>
          <CampoDeFecha nombre="Fecha de la venta" valor={fecha} alElegir={setFecha} />
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setRegistrando(true);
            }}
          >
            Registrar régimen
          </Boton>
        </>
      }
    >
      <SegunConsulta
        consulta={consulta}
        icono={Landmark}
        espera="Tus tasas de impuesto aparecerán aquí"
        explica="Tu régimen, la tasa de IGV de la fecha elegida y el monto por bolsa."
      >
        {(tasas) => (
          <dl className="datos">
            <div>
              <dt>Régimen</dt>
              <dd>
                {tasas.regimen === null ? 'Sin registrar en esta fecha' : REGIMENES[tasas.regimen]}
              </dd>
            </div>
            <div>
              <dt>Tasa de IGV</dt>
              <dd>{tasas.igv_tasa_bp === null ? 'Sin dato' : porcentaje(tasas.igv_tasa_bp)}</dd>
            </div>
            <div>
              <dt>Monto por bolsa</dt>
              <dd>
                {tasas.icbper_monto_cent === null ? 'Sin dato' : soles(tasas.icbper_monto_cent)}
              </dd>
            </div>
            <div>
              <dt>Vigencia</dt>
              <dd>
                {tasas.vigente_desde === null
                  ? 'Sin dato'
                  : `Desde el ${fechaCorta(tasas.vigente_desde)}`}
                {tasas.vigente_hasta !== null && ` hasta el ${fechaCorta(tasas.vigente_hasta)}`}
              </dd>
            </div>
            {tasas.regimenes.length > 0 && (
              <div>
                <dt>Registrados</dt>
                <dd>
                  {tasas.regimenes.map(({ regimen, vigente_desde }) => (
                    <div key={vigente_desde}>
                      {REGIMENES[regimen]}, desde el {fechaCorta(vigente_desde)}
                    </div>
                  ))}
                </dd>
              </div>
            )}
          </dl>
        )}
      </SegunConsulta>
      {registrando && (
        <FormularioCorto
          titulo="Registrar régimen"
          campos={CAMPOS}
          inicial={{ vigente_desde: fecha }}
          ruta={RUTAS.regimen.ruta}
          hecho="El régimen quedó registrado."
          alCerrar={() => {
            setRegistrando(false);
          }}
          alTerminar={() => {
            setRegistrando(false);
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

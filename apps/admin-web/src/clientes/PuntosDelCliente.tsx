import { Pencil, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { useParteDe } from '../api/parte';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { fechaCorta, soles } from '../util/formato';

type Motivo = 'acumulacion' | 'canje' | 'vencimiento' | 'ajuste';

interface PuntosDeCliente {
  programa_activo: boolean;
  saldo: number;
  valor_cent: number;
  vencen_pronto: number;
  movimientos: {
    id: number;
    puntos: number;
    motivo: Motivo;
    nota: string | null;
    creado_en: string;
  }[];
}

const MOTIVOS: Record<Motivo, string> = {
  acumulacion: 'Por un consumo',
  canje: 'Usados al pagar',
  vencimiento: 'Vencidos',
  ajuste: 'Cambio a mano',
};
const CAMPOS: readonly DefinicionDeCampo[] = [
  {
    clave: 'sentido',
    etiqueta: 'Qué haces',
    tipo: 'lista',
    opciones: [
      { valor: 'sumar', nombre: 'Sumar puntos' },
      { valor: 'quitar', nombre: 'Quitar puntos' },
    ],
    inicial: 'sumar',
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'puntos',
    etiqueta: 'Cuántos',
    tipo: 'entero',
    minimo: 1,
    maximo: 1000000,
    obligatorio: true,
    mitad: true,
  },
  { clave: 'nota', etiqueta: 'Por qué', tipo: 'texto', maximo: 200, obligatorio: true },
];

export function PuntosDelCliente({ cliente }: { cliente: number }) {
  const consulta = useParteDe<PuntosDeCliente>('clientes', cliente, 'puntos');
  const [abierto, setAbierto] = useState(false);
  const activo = consulta.tipo === 'lista' && consulta.datos.programa_activo;
  return (
    <Tarjeta
      titulo="Puntos"
      accion={
        <Boton
          icono={Pencil}
          motivo={activo ? null : 'Primero activa tu programa de puntos'}
          onClick={() => {
            setAbierto(true);
          }}
        >
          Sumar o quitar
        </Boton>
      }
    >
      <SegunConsulta consulta={consulta} espera="Sus puntos aparecerán aquí" icono={Sparkles}>
        {({ saldo, valor_cent, vencen_pronto, movimientos }) =>
          movimientos.length === 0 ? (
            <Vacio icono={Sparkles} titulo="Todavía no tiene puntos" />
          ) : (
            <>
              <dl className="datos">
                <div>
                  <dt>Tiene</dt>
                  <dd>{saldo} puntos</dd>
                </div>
                <div>
                  <dt>Valen</dt>
                  <dd>{soles(valor_cent)}</dd>
                </div>
                {vencen_pronto > 0 && (
                  <div>
                    <dt>Vencen en 30 días</dt>
                    <dd>{vencen_pronto} puntos</dd>
                  </div>
                )}
              </dl>
              <ul className="renglones">
                {movimientos.map(({ id, puntos, motivo, nota, creado_en }) => (
                  <li key={id}>
                    <span className="recortado">
                      {nota ?? MOTIVOS[motivo]}
                      <small>{fechaCorta(creado_en)}</small>
                    </span>
                    <strong className="renglon-valor">
                      {puntos > 0 ? '+' : ''}
                      {puntos}
                    </strong>
                  </li>
                ))}
              </ul>
            </>
          )
        }
      </SegunConsulta>
      {abierto && (
        <FormularioCorto
          titulo="Sumar o quitar puntos"
          campos={CAMPOS}
          ruta={`${RUTAS.clientes.ruta}/${String(cliente)}/puntos`}
          hecho="Los puntos quedaron actualizados."
          cuerpoDe={({ sentido, puntos, nota }) => ({
            puntos: sentido === 'quitar' ? -Number(puntos) : Number(puntos),
            nota,
          })}
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

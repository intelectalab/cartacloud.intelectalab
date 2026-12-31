import { Pencil, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { soles } from '../util/formato';

interface Programa {
  activo: boolean;
  cent_por_punto: number | null;
  valor_punto_cent: number | null;
  vence_meses: number | null;
  canje: 'descuento' | null;
}

const CAMPOS: readonly DefinicionDeCampo[] = [
  { clave: 'activo', etiqueta: 'Dar puntos', tipo: 'interruptor' },
  {
    clave: 'cent_por_punto',
    etiqueta: 'Un punto por cada',
    tipo: 'decimal',
    decimales: 2,
    maximo: 100000000,
    unidad: 'soles',
    obligatorio: true,
    mitad: true,
    ayuda:
      'Cuenta lo que consume con IGV, ya con descuentos. No cuenta propina, recargo, envío ni bolsas.',
  },
  {
    clave: 'valor_punto_cent',
    etiqueta: 'Cada punto vale',
    tipo: 'decimal',
    decimales: 2,
    maximo: 1000000,
    unidad: 'soles',
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'vence_meses',
    etiqueta: 'Vencen después de',
    tipo: 'entero',
    minimo: 1,
    maximo: 120,
    unidad: 'meses',
    ayuda: 'Vacío es sin vencimiento.',
  },
  {
    clave: 'canje',
    etiqueta: 'Usar los puntos al pagar',
    tipo: 'lista',
    opciones: [{ valor: 'descuento', nombre: 'Como descuento' }],
    ayuda:
      'Consulta con tu contador antes de activarlo: el descuento baja el monto del comprobante.',
  },
];

export function Puntos() {
  const consulta = useConsulta<Programa>('programaDePuntos');
  const [abierto, setAbierto] = useState(false);
  return (
    <SegunConsulta
      consulta={consulta}
      espera="Tu programa de puntos aparecerá aquí"
      icono={Sparkles}
    >
      {(programa) => {
        const { activo, cent_por_punto, valor_punto_cent, vence_meses, canje } = programa;
        const configurar = (
          <Boton
            icono={Pencil}
            variante={activo ? 'secundario' : 'principal'}
            onClick={() => {
              setAbierto(true);
            }}
          >
            Configurar
          </Boton>
        );
        return (
          <>
            {!activo || cent_por_punto === null || valor_punto_cent === null ? (
              <Vacio icono={Sparkles} titulo="No estás dando puntos" accion={configurar}>
                Tus clientes ganan puntos con cada consumo y vuelven a usarlos.
              </Vacio>
            ) : (
              <>
                <dl className="datos">
                  {[
                    ['Un punto por cada', soles(cent_por_punto)],
                    ['Cada punto vale', soles(valor_punto_cent)],
                    [
                      'Vencen',
                      vence_meses === null
                        ? 'No vencen'
                        : `Después de ${String(vence_meses)} meses`,
                    ],
                    ['Al pagar', canje === null ? 'Todavía no se usan' : 'Se usan como descuento'],
                  ].map(([nombre, valor]) => (
                    <div key={nombre}>
                      <dt>{nombre}</dt>
                      <dd>{valor}</dd>
                    </div>
                  ))}
                </dl>
                <div className="acciones-varias">{configurar}</div>
              </>
            )}
            {abierto && (
              <FormularioCorto
                titulo="Programa de puntos"
                campos={CAMPOS}
                inicial={cent_por_punto === null ? { activo: true } : { ...programa }}
                metodo="modificar"
                ruta={RUTAS.programaDePuntos.ruta}
                hecho="El programa de puntos quedó guardado."
                alCerrar={() => {
                  setAbierto(false);
                }}
                alTerminar={() => {
                  setAbierto(false);
                  if (consulta.tipo === 'lista') consulta.recargar();
                }}
              />
            )}
          </>
        );
      }}
    </SegunConsulta>
  );
}

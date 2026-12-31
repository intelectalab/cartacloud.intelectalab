import { Ban, CalendarCheck, FlagTriangleRight, Pencil, Printer, Send, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { useConFiltros } from '../estructura/filtros';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { FormularioDeRecurso } from '../recursos/FormularioDeRecurso';
import { RECURSOS } from '../recursos/recursos';
import type { Cotizacion, Estado } from './tipos';

const DEL_ACUERDO = new Set(['fecha_evento', 'duracion_horas', 'ambiente_id']);
const AL_CERRAR: DefinicionDeCampo[] = [
  {
    clave: 'costo_real_cent',
    etiqueta: 'Cuánto costó de verdad',
    tipo: 'decimal',
    decimales: 2,
    maximo: 100000000000,
    unidad: 'soles',
    ayuda: 'Insumos, personal y otros gastos, sin IGV. Se compara con lo que habías previsto.',
  },
  {
    clave: 'horas_personal_reales',
    etiqueta: 'Horas de personal',
    tipo: 'entero',
    maximo: 100000,
  },
];
const PASOS = {
  enviada: {
    texto: 'Marcar como enviada',
    icono: Send,
    hecho: 'La cotización quedó como enviada.',
  },
  confirmada: {
    texto: 'Confirmar evento',
    icono: CalendarCheck,
    hecho: 'El evento quedó confirmado.',
  },
  borrador: {
    texto: 'Regresar a borrador',
    icono: Undo2,
    hecho: 'Ya puedes cambiar la cotización.',
  },
} as const;

type Abierto = 'editar' | 'cerrar' | 'cancelar';

export function AccionesDeCotizacion({
  cotizacion,
  recargar,
}: {
  cotizacion: Cotizacion;
  recargar: () => void;
}) {
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const { enviar, enviando } = useEnvio();
  const [abierto, setAbierto] = useState<Abierto | null>(null);
  const { id, estado, puede_pasar_a: siguientes } = cotizacion;
  const ruta = `${RUTAS.cotizaciones.ruta}/${String(id)}`;
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  const pasar = async (nuevo: keyof typeof PASOS) => {
    const hecho = await enviar('crear', `${ruta}/estado`, { estado: nuevo }, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', PASOS[nuevo].hecho);
    recargar();
  };
  const sigue = (cual: Estado) => siguientes.includes(cual);
  const vacia = estado === 'borrador' && cotizacion.total_cent === 0;

  return (
    <div className="acciones-varias">
      {(['borrador', 'enviada', 'confirmada'] as const).filter(sigue).map((nuevo) => (
        <Boton
          key={nuevo}
          icono={PASOS[nuevo].icono}
          variante={nuevo === 'borrador' ? 'secundario' : 'principal'}
          motivo={
            enviando ? 'Guardando' : vacia && nuevo === 'enviada' ? 'Agrega un plato o cargo' : null
          }
          onClick={() => {
            void pasar(nuevo);
          }}
        >
          {PASOS[nuevo].texto}
        </Boton>
      ))}
      {estado === 'confirmada' && (
        <Boton
          icono={FlagTriangleRight}
          variante="principal"
          motivo={sigue('cerrada') ? null : 'Podrás cerrarlo desde el día del evento'}
          onClick={() => {
            setAbierto('cerrar');
          }}
        >
          Cerrar evento
        </Boton>
      )}
      <Boton
        icono={Printer}
        onClick={() => {
          void navegar(conFiltros(`/eventos/cotizaciones/${String(id)}/documento`));
        }}
      >
        Imprimir
      </Boton>
      {(estado === 'borrador' || estado === 'confirmada') && (
        <Boton
          icono={Pencil}
          onClick={() => {
            setAbierto('editar');
          }}
        >
          {estado === 'borrador' ? 'Editar' : 'Cambiar fecha'}
        </Boton>
      )}
      {sigue('cancelada') && (
        <Boton
          icono={Ban}
          onClick={() => {
            setAbierto('cancelar');
          }}
        >
          Cancelar evento
        </Boton>
      )}
      {abierto === 'editar' && estado === 'borrador' && (
        <FormularioDeRecurso
          recurso="cotizaciones"
          fila={cotizacion}
          alCerrar={cerrar}
          alGuardar={terminar}
        />
      )}
      {abierto === 'editar' && estado === 'confirmada' && (
        <FormularioCorto
          titulo="Cambiar fecha o ambiente"
          campos={RECURSOS.cotizaciones.campos.filter(({ clave }) => DEL_ACUERDO.has(clave))}
          inicial={cotizacion}
          metodo="modificar"
          ruta={ruta}
          hecho="El evento quedó actualizado."
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto === 'cerrar' && (
        <FormularioCorto
          titulo="Cerrar evento"
          campos={AL_CERRAR}
          sinCambios
          ruta={`${ruta}/estado`}
          hecho="El evento quedó cerrado."
          guardar="Cerrar evento"
          cuerpoDe={(valores) => ({ ...valores, estado: 'cerrada' })}
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto === 'cancelar' && (
        <ConfirmarConMotivo
          titulo="Cancelar el evento"
          aceptar="Cancelar evento"
          ruta={`${ruta}/estado`}
          datos={{ estado: 'cancelada' }}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'El evento quedó cancelado.');
            terminar();
          }}
        >
          {cotizacion.adelantado_cent > 0
            ? 'El ambiente y la fecha quedan libres. Los adelantos siguen registrados: acuerda con tu cliente si los devuelves.'
            : 'Ya no podrás cambiarla ni recuperarla.'}
        </ConfirmarConMotivo>
      )}
    </div>
  );
}

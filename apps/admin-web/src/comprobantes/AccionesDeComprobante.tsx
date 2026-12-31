import { FileX2, FilePlus2, ReceiptText, RotateCw, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { useSesion } from '../estructura/sesion';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { numero } from '../util/formato';
import type { ComprobanteCompleto } from './tipos';

type Abierta = 'nota' | 'baja' | 'factura' | 'emitir' | null;

const POR_PLATO = '07';
const RUC: DefinicionDeCampo = {
  clave: 'ruc',
  etiqueta: 'RUC',
  tipo: 'texto',
  obligatorio: true,
  maximo: 11,
  patron: { regla: /^\d{11}$/, mensaje: 'Escribe las 11 cifras del RUC.' },
};
const CLIENTE: readonly DefinicionDeCampo[] = [
  RUC,
  {
    clave: 'razon_social',
    etiqueta: 'Razón social',
    tipo: 'texto',
    obligatorio: true,
    maximo: 200,
  },
  { clave: 'direccion', etiqueta: 'Dirección', tipo: 'texto', maximo: 300 },
];
const NOTA: readonly DefinicionDeCampo[] = [
  {
    clave: 'motivo_codigo',
    etiqueta: 'Qué pasó',
    tipo: 'lista',
    obligatorio: true,
    opciones: [
      { valor: '01', nombre: 'Se anula toda la venta' },
      { valor: '02', nombre: 'El RUC estaba equivocado' },
      { valor: '06', nombre: 'Se devolvió todo' },
      { valor: POR_PLATO, nombre: 'Se devolvieron algunos platos' },
    ],
  },
  {
    clave: 'motivo',
    etiqueta: 'Motivo',
    tipo: 'texto',
    obligatorio: true,
    maximo: 100,
    ayuda: 'Aparece en la nota que recibe el cliente.',
  },
];

const claveDe = (orden: number) => `linea_${String(orden)}`;

function camposDeNota(datos: ComprobanteCompleto) {
  const platos = datos.lineas.map(({ orden, descripcion, cantidad_mil }): DefinicionDeCampo => ({
    clave: claveDe(orden),
    etiqueta: descripcion,
    tipo: 'decimal',
    decimales: 3,
    maximo: cantidad_mil,
    unidad: `de ${numero(cantidad_mil)}`,
  }));
  return (borrador: Borrador) =>
    borrador['motivo_codigo'] === POR_PLATO ? [...NOTA, ...platos] : NOTA;
}

const irA = (respuesta: unknown): string =>
  `/caja/comprobantes/${encodeURIComponent((respuesta as { id: string }).id)}`;

export function AccionesDeComprobante({
  datos,
  recargar,
}: {
  datos: ComprobanteCompleto;
  recargar: () => void;
}) {
  const { capacidades } = useSesion();
  const [abierta, setAbierta] = useState<Abierta>(null);
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const navegar = useNavigate();
  const ruta = `${RUTAS.comprobantes.ruta}/${encodeURIComponent(datos.id)}`;
  const corrige = capacidades.has('comprobante.anular');
  const cerrar = () => {
    setAbierta(null);
  };
  const reenviar = async () => {
    const hecho = await enviar('crear', `${ruta}/reintento`, undefined, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return;
    avisar('bien', 'Se volverá a enviar en los próximos minutos.');
    recargar();
  };
  const { puede } = datos;
  const opciones = [
    { id: 'nota', visible: corrige && puede.nota, nombre: 'Nota de crédito', icono: Undo2 },
    {
      id: 'factura',
      visible: corrige && puede.factura,
      nombre: 'Cambiar a factura',
      icono: ReceiptText,
    },
    { id: 'baja', visible: corrige && puede.baja, nombre: 'Dar de baja', icono: FileX2 },
    {
      id: 'emitir',
      visible: capacidades.has('venta.cobrar') && puede.emitir_de_nuevo,
      nombre: 'Emitir una nueva',
      icono: FilePlus2,
    },
  ] as const;
  const visibles = opciones.filter(({ visible }) => visible);
  const reenvia = corrige && puede.reenvio;
  if (visibles.length === 0 && !reenvia) return null;

  return (
    <>
      <div className="acciones-varias">
        {reenvia && (
          <Boton
            icono={RotateCw}
            variante="principal"
            motivo={enviando ? 'Guardando' : null}
            onClick={() => {
              void reenviar();
            }}
          >
            Volver a enviar
          </Boton>
        )}
        {visibles.map(({ id, nombre, icono }) => (
          <Boton
            key={id}
            icono={icono}
            onClick={() => {
              setAbierta(id);
            }}
          >
            {nombre}
          </Boton>
        ))}
      </div>
      {abierta === 'nota' && (
        <FormularioCorto
          titulo="Nota de crédito"
          campos={camposDeNota(datos)}
          ruta={`${ruta}/nota-credito`}
          hecho="La nota de crédito quedó emitida."
          guardar="Emitir"
          cuerpoDe={({ motivo_codigo, motivo, ...platos }) => ({
            motivo_codigo,
            motivo,
            ...(motivo_codigo === POR_PLATO && {
              lineas: datos.lineas.flatMap(({ orden }) => {
                const cantidad = platos[claveDe(orden)];
                return typeof cantidad === 'number' && cantidad > 0
                  ? [{ orden, cantidad_mil: cantidad }]
                  : [];
              }),
            }),
          })}
          alCerrar={cerrar}
          alTerminar={(respuesta) => {
            void navegar(irA(respuesta));
            cerrar();
          }}
        />
      )}
      {abierta === 'factura' && (
        <FormularioCorto
          titulo="Cambiar a factura"
          campos={CLIENTE}
          ruta={`${RUTAS.cuentas.ruta}/${encodeURIComponent(datos.venta_id ?? '')}/boleta-a-factura`}
          hecho="La factura quedó emitida y la boleta, corregida con una nota."
          guardar="Emitir"
          cuerpoDe={(valores) => ({ ...valores, comprobante_id: datos.id })}
          alCerrar={cerrar}
          alTerminar={(respuesta) => {
            void navegar(irA((respuesta as { factura: unknown }).factura));
            cerrar();
          }}
        />
      )}
      {abierta === 'emitir' && (
        <FormularioCorto
          titulo="Emitir una nueva factura"
          campos={CLIENTE}
          inicial={{
            ruc: datos.cliente_num_doc,
            razon_social: datos.cliente_nombre,
            direccion: datos.cliente_direccion,
          }}
          sinCambios
          ruta={RUTAS.comprobantes.ruta}
          hecho="La factura quedó emitida."
          guardar="Emitir"
          cuerpoDe={({ ruc, razon_social, direccion }) => ({
            local_id: datos.local_id,
            venta_id: datos.venta_id,
            tipo: '01',
            cliente: { tipo_doc: '6', num_doc: ruc, nombre: razon_social, direccion },
          })}
          alCerrar={cerrar}
          alTerminar={(respuesta) => {
            void navegar(irA(respuesta));
            cerrar();
          }}
        />
      )}
      {abierta === 'baja' && (
        <ConfirmarConMotivo
          titulo="Dar de baja"
          aceptar="Dar de baja"
          ruta={`${ruta}/baja`}
          minimo={3}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            avisar('bien', 'La baja quedó pedida.');
            recargar();
          }}
        >
          Úsalo solo si no se entregó al cliente. Su número no se vuelve a usar.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

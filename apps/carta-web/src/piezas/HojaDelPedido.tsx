import { porcentaje, soles } from '@panel/util/formato';
import { clases } from '@panel/util/clases';
import { useState } from 'react';
import { useEnvio, type Creado } from '../api';
import {
  cambiarCantidad,
  consumoDe,
  MAXIMO_POR_LINEA,
  opcionesDe,
  type Linea,
  type LineaConPlato,
} from '../pedido';
import type { Canal, Portal } from '../tipos';
import { Campo } from './Campo';
import { Cantidad } from './Cantidad';
import { Aviso } from './Espera';
import { Hoja } from './Hoja';

const MAXIMO_DE_BOLSAS = 20;
const VACIO = { nombre: '', telefono: '', direccion: '', referencia: '', nota: '' };

const Importe = ({ nombre, cent }: { nombre: string; cent: number }) => (
  <div>
    <dt>{nombre}</dt>
    <dd>{soles(cent)}</dd>
  </div>
);

export function HojaDelPedido({
  codigo,
  canal,
  portal,
  lineas,
  alCambiar,
  alCerrar,
  alEnviar,
  alFallar,
}: {
  codigo: string;
  canal: Canal;
  portal: Portal;
  lineas: readonly LineaConPlato[];
  alCambiar: (lineas: Linea[]) => void;
  alCerrar: () => void;
  alEnviar: (respuesta: Creado) => void;
  alFallar: () => void;
}) {
  const [datos, setDatos] = useState(VACIO);
  const [zonaId, setZonaId] = useState<number | null>(null);
  const [llevar, setLlevar] = useState(false);
  const [bolsas, setBolsas] = useState(1);
  const { enviar, enviando, problema } = useEnvio(alEnviar);
  const poner = (campo: keyof typeof VACIO) => (valor: string) => {
    setDatos((antes) => ({ ...antes, [campo]: valor }));
  };

  const paraLlevar = canal === 'para_llevar' || canal === 'delivery' || llevar;
  const usaBolsas = paraLlevar && portal.bolsa_cent !== null;
  const zona = portal.zonas.find(({ id }) => id === zonaId);
  const consumo = consumoDe(lineas);
  const bolsasCent = usaBolsas ? bolsas * (portal.bolsa_cent ?? 0) : 0;
  const envio = canal === 'delivery' ? (zona?.costo_cent ?? 0) : 0;
  const total = consumo + bolsasCent + envio;
  const minimo = canal === 'delivery' ? portal.delivery_minimo_cent : 0;
  const recargo = canal === 'qr_mesa' ? portal.recargo_consumo_bp : 0;
  const motivo =
    lineas.length === 0
      ? 'Agrega un plato'
      : lineas.some(({ plato }) => plato === undefined)
        ? 'Quita lo agotado para seguir'
        : consumo < minimo
          ? `Faltan ${soles(minimo - consumo)} para el mínimo`
          : canal === 'delivery' && zona === undefined
            ? 'Elige tu zona'
            : null;

  const mandar = () => {
    if (motivo !== null) return;
    const opcional = (valor: string) => (valor.trim() === '' ? null : valor.trim());
    enviar(`/enlaces/${codigo}/pedidos`, {
      canal,
      lineas: lineas.map(({ linea }) => ({ ...linea, nota: opcional(linea.nota) })),
      nota: opcional(datos.nota),
      total_cent: total,
      ...(canal === 'qr_mesa' ? {} : { nombre: opcional(datos.nombre) }),
      ...(canal === 'para_llevar' || canal === 'delivery'
        ? { telefono: opcional(datos.telefono.replace(/[\s-]/g, '')) }
        : {}),
      ...(canal === 'delivery'
        ? {
            zona_id: zonaId,
            direccion: opcional(datos.direccion),
            referencia: opcional(datos.referencia),
          }
        : {}),
      ...(canal === 'kiosco' ? { para_llevar: llevar } : {}),
      ...(usaBolsas ? { bolsas } : {}),
    });
  };
  const desactualizado =
    problema?.codigo === 'precio_cambio' || problema?.codigo === 'plato_no_disponible';

  return (
    <Hoja
      titulo="Tu pedido"
      alCerrar={alCerrar}
      pie={
        desactualizado ? (
          <button type="button" className="accion" onClick={alFallar}>
            Ver los precios de ahora
          </button>
        ) : (
          <button
            type="submit"
            form="pedido"
            className="accion"
            disabled={motivo !== null || enviando}
          >
            {motivo ?? (enviando ? 'Enviando' : `Pedir ${soles(total)}`)}
          </button>
        )
      }
    >
      <form
        id="pedido"
        noValidate={false}
        onSubmit={(evento) => {
          evento.preventDefault();
          mandar();
        }}
      >
        <ul className="lineas">
          {lineas.map(({ linea, plato, totalCent }, i) => (
            <li key={`${String(linea.producto_id)}-${linea.opciones.join()}-${linea.nota}`}>
              <div>
                <strong className={clases(plato === undefined && 'agotado')}>
                  {plato?.nombre ?? 'Ya no está disponible'}
                </strong>
                {plato && linea.opciones.length > 0 && (
                  <small>
                    {opcionesDe(plato, linea.opciones)
                      .map(({ nombre }) => nombre)
                      .join(', ')}
                  </small>
                )}
                {linea.nota !== '' && <small>{linea.nota}</small>}
              </div>
              <Cantidad
                valor={linea.cantidad}
                minimo={0}
                maximo={plato === undefined ? linea.cantidad : MAXIMO_POR_LINEA}
                de={plato?.nombre ?? 'este plato'}
                alCambiar={(cantidad) => {
                  alCambiar(
                    cambiarCantidad(
                      lineas.map((una) => una.linea),
                      i,
                      plato === undefined ? 0 : cantidad,
                    ),
                  );
                }}
              />
              <span className="importe">{plato === undefined ? '' : soles(totalCent)}</span>
            </li>
          ))}
        </ul>

        {canal === 'kiosco' && (
          <fieldset className="dos">
            <legend>¿Dónde lo comes?</legend>
            {[false, true].map((afuera) => (
              <label
                key={String(afuera)}
                className={clases('opcion', llevar === afuera && 'elegida')}
              >
                <input
                  type="radio"
                  name="donde"
                  checked={llevar === afuera}
                  onChange={() => {
                    setLlevar(afuera);
                  }}
                />
                <span>{afuera ? 'Para llevar' : 'Aquí'}</span>
              </label>
            ))}
          </fieldset>
        )}
        {canal === 'delivery' && (
          <fieldset className="opciones">
            <legend>Zona de reparto</legend>
            {portal.zonas.map((una) => (
              <label key={una.id} className={clases('opcion', zonaId === una.id && 'elegida')}>
                <input
                  type="radio"
                  name="zona"
                  checked={zonaId === una.id}
                  onChange={() => {
                    setZonaId(una.id);
                  }}
                />
                <span>{una.nombre}</span>
                <span>{una.costo_cent === 0 ? 'Gratis' : soles(una.costo_cent)}</span>
              </label>
            ))}
          </fieldset>
        )}
        {canal !== 'qr_mesa' && (
          <Campo
            nombre="Tu nombre"
            valor={datos.nombre}
            alCambiar={poner('nombre')}
            completar={canal === 'kiosco' ? undefined : 'name'}
            error={problema?.campos['nombre']}
          />
        )}
        {(canal === 'para_llevar' || canal === 'delivery') && (
          <Campo
            nombre="Teléfono"
            tipo="tel"
            maximo={16}
            valor={datos.telefono}
            alCambiar={poner('telefono')}
            completar="tel"
            error={problema?.campos['telefono']}
          />
        )}
        {canal === 'delivery' && (
          <>
            <Campo
              nombre="Dirección"
              maximo={200}
              valor={datos.direccion}
              alCambiar={poner('direccion')}
              completar="street-address"
              error={problema?.campos['direccion']}
            />
            <Campo
              nombre="Referencia"
              maximo={200}
              valor={datos.referencia}
              alCambiar={poner('referencia')}
              opcional
            />
          </>
        )}
        {usaBolsas && (
          <div className="bolsas">
            <div>
              <strong>Bolsas</strong>
              <small>{soles(portal.bolsa_cent ?? 0)} de impuesto por cada una</small>
            </div>
            <Cantidad
              valor={bolsas}
              minimo={0}
              maximo={MAXIMO_DE_BOLSAS}
              de="bolsas"
              alCambiar={setBolsas}
            />
          </div>
        )}
        <Campo nombre="Nota" maximo={200} valor={datos.nota} alCambiar={poner('nota')} opcional />
        <dl className="cuenta">
          <Importe nombre="Platos" cent={consumo} />
          {bolsasCent > 0 && <Importe nombre="Bolsas" cent={bolsasCent} />}
          {canal === 'delivery' && zona && <Importe nombre="Envío" cent={envio} />}
          <Importe nombre="Total" cent={total} />
        </dl>
        {recargo > 0 && (
          <p className="tenue">
            {portal.recargo_texto ?? 'Recargo al consumo'}: se suma {porcentaje(recargo)} en la
            cuenta.
          </p>
        )}
        <p className="tenue">
          {canal === 'delivery' ? 'Pagas al recibir.' : 'Pagas en caja.'}
          {canal === 'delivery' || canal === 'para_llevar'
            ? ' El pago en línea no está disponible.'
            : ''}
        </p>
        <Aviso problema={problema} />
      </form>
    </Hoja>
  );
}

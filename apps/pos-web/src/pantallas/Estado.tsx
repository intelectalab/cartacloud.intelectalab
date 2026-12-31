import {
  Clock,
  Cloud,
  CloudOff,
  CloudUpload,
  Download,
  HardDrive,
  Power,
  RefreshCw,
  TriangleAlert,
  type LucideIcon,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import type { Comprobante, Operacion } from '../datos/tipos';
import {
  actualizar,
  instalar,
  useArranqueSinRed,
  useInstalacion,
  useVersionNueva,
} from '../estado/aplicacion';
import { useAhora, useFoto, useLugar, useSincronizacion, useTienda } from '../estado/contexto';
import { soles } from '../util/dinero';
import { duracion, horaCorta } from '../util/tiempo';
import { nombreDelComprobante, numeroDelComprobante } from './formas';

const NOMBRES: Record<Operacion['tipo'], string> = {
  'venta.registrar': 'Venta',
  'venta.anular': 'Anulación de venta',
  'agotado.cambiar': 'Plato agotado',
  'marcacion.registrar': 'Entrada o salida',
  'item.anular': 'Plato anulado',
  'comprobante.emitir': 'Comprobante',
  'nota_credito.emitir': 'Nota de crédito',
  'turno.abrir': 'Apertura de turno',
  'turno.cerrar': 'Cierre de turno',
  'caja.movimiento': 'Movimiento de efectivo',
  'autorizacion.registrar': 'Autorización',
  'bitacora.local': 'Registro de actividad',
};
const ULTIMOS = 8;
const UN_MINUTO = 60_000;

function Dato({
  icono: Icono,
  titulo,
  children,
}: {
  icono: LucideIcon;
  titulo: string;
  children: ReactNode;
}) {
  return (
    <div className="dato">
      <Icono size={21} aria-hidden />
      <div>
        <strong>{titulo}</strong>
        <small>{children}</small>
      </div>
    </div>
  );
}

export function Estado({ alCerrar }: { alCerrar: () => void }) {
  const tienda = useTienda();
  const { cola, rechazos, reloj } = useFoto();
  const { empresa } = useLugar();
  const { enLinea, trabajando, problema } = useSincronizacion();
  const ahora = useAhora();
  const instalacion = useInstalacion();
  const version = useVersionNueva();
  const arranque = useArranqueSinRed();
  const [protegido, setProtegido] = useState<boolean | null>(null);
  const [ultimos, setUltimos] = useState<Comprobante[]>([]);
  useEffect(() => {
    let vigente = true;
    void navigator.storage.persisted().then(async (ya) => {
      const seguro = ya || (await navigator.storage.persist());
      if (vigente) setProtegido(seguro);
    });
    void tienda.ultimosComprobantes(ULTIMOS).then((lista) => {
      if (vigente) setUltimos(lista);
    });
    return () => {
      vigente = false;
    };
  }, [tienda]);
  const [primera] = cola;
  const minutos = Math.round(Math.abs(reloj.desfaseMs) / UN_MINUTO);
  return (
    <Hoja titulo="Estado de este equipo" alCerrar={alCerrar}>
      <div className="estado">
        <Dato
          icono={enLinea ? Cloud : CloudOff}
          titulo={enLinea ? 'Conectado a CartaCloud' : 'Sin conexión con CartaCloud'}
        >
          {problema === 'falla' || problema === 'detenida'
            ? 'CartaCloud no pudo recibir todo. Se vuelve a intentar solo.'
            : enLinea
              ? 'La carta y las ventas se actualizan solas.'
              : 'Puedes seguir vendiendo. Todo se guarda aquí.'}
        </Dato>
        <Dato
          icono={CloudUpload}
          titulo={
            cola.length === 0
              ? 'Nada por subir'
              : cola.length === 1
                ? '1 registro por subir'
                : `${String(cola.length)} registros por subir`
          }
        >
          {primera
            ? `El más antiguo espera hace ${duracion(ahora - Date.parse(primera.horaDispositivo))}.`
            : 'Las ventas de este equipo ya están en CartaCloud.'}
        </Dato>
        <Dato icono={Clock} titulo={minutos < 1 ? 'La hora es correcta' : 'La hora está desfasada'}>
          {minutos < 1
            ? 'Coincide con la de CartaCloud en el último contacto.'
            : `La diferencia es de ${String(minutos)} min.`}
        </Dato>
        <Dato
          icono={Power}
          titulo={
            arranque === 'listo' ? 'Abre sin internet' : 'Todavía no puede abrir sin internet'
          }
        >
          {arranque === 'listo'
            ? 'La aplicación está guardada en este equipo.'
            : arranque === 'preparando'
              ? 'Se está guardando. Mantén la conexión un momento.'
              : 'Este navegador no guarda la aplicación. Usa Chrome o Edge y no cierres esta pestaña.'}
        </Dato>
        {protegido !== null && (
          <Dato
            icono={HardDrive}
            titulo={protegido ? 'Datos protegidos' : 'Datos sin protección completa'}
          >
            {protegido
              ? 'El navegador no los borrará para liberar espacio.'
              : 'Instala la aplicación para que el navegador no los borre. No limpies sus datos.'}
          </Dato>
        )}
        <div className="fila">
          <Boton
            icono={RefreshCw}
            motivo={trabajando ? 'Ya se está sincronizando' : null}
            onClick={() => {
              void tienda.motor.sincronizar();
            }}
          >
            Sincronizar ahora
          </Boton>
          {instalacion && (
            <Boton
              icono={Download}
              onClick={() => {
                void instalar();
              }}
            >
              Instalar
            </Boton>
          )}
          {version && (
            <Boton icono={RefreshCw} variante="principal" onClick={actualizar}>
              Usar la versión nueva
            </Boton>
          )}
        </div>

        {rechazos.length > 0 && (
          <section>
            <h3>No se aceptaron</h3>
            <p className="tenue">
              Siguen guardados en este equipo. Avisa a quien administra la empresa.
            </p>
            <ul className="lista-simple">
              {rechazos.map((rechazo) => (
                <li key={rechazo.operacionUuid}>
                  <TriangleAlert size={18} aria-hidden />
                  <span>
                    {NOMBRES[rechazo.tipo]}
                    <small>{rechazo.detalle || 'No se pudo registrar'}</small>
                  </span>
                  <time>{horaCorta(rechazo.horaDispositivo, empresa.zonaHoraria)}</time>
                </li>
              ))}
            </ul>
          </section>
        )}
        {ultimos.length > 0 && (
          <section>
            <h3>Últimos comprobantes</h3>
            <ul className="lista-simple">
              {ultimos.map(({ id, tipo, serie, correlativo, importeTotalCent, emitidoEn }) => (
                <li key={id}>
                  <span>
                    {nombreDelComprobante(tipo)} {numeroDelComprobante(serie, correlativo)}
                    <small>{horaCorta(emitidoEn, empresa.zonaHoraria)}</small>
                  </span>
                  <em>{soles(importeTotalCent)}</em>
                </li>
              ))}
            </ul>
          </section>
        )}
      </div>
    </Hoja>
  );
}

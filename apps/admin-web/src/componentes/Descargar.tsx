import { Download, FileSpreadsheet, FileText } from 'lucide-react';
import { useRef, useState } from 'react';
import { comoProblema, useApi } from '../api/contexto';
import type { Parametros } from '../api/cliente';
import { RUTAS } from '../api/rutas';
import { useSesion } from '../estructura/sesion';
import { hoyEnLima } from '../util/fechas';
import { useAvisar } from './Avisos';
import { Boton } from './Boton';
import { Flotante } from './Flotante';

export interface Descarga {
  reporte: string;
  parametros?: Parametros;
}

const FORMATOS = [
  { id: 'excel', nombre: 'Excel', extension: 'xlsx', icono: FileSpreadsheet },
  { id: 'pdf', nombre: 'PDF', extension: 'pdf', icono: FileText },
] as const;

export function guardarArchivo(archivo: Blob, nombre: string): void {
  const direccion = URL.createObjectURL(archivo);
  const enlace = document.createElement('a');
  enlace.href = direccion;
  enlace.download = nombre;
  document.body.append(enlace);
  enlace.click();
  enlace.remove();
  setTimeout(() => {
    URL.revokeObjectURL(direccion);
  }, 60_000);
}

export function pedidoDe({ reporte, parametros = {} }: Descarga, formato: string) {
  const { local_id: local, desde, hasta, ...resto } = parametros;
  const filtros = Object.fromEntries(
    Object.entries(resto).flatMap(([clave, valor]) =>
      valor === undefined || valor === null || valor === '' ? [] : [[clave, String(valor)]],
    ),
  );
  return {
    reporte,
    formato,
    ...(local === undefined || local === null ? {} : { local_id: Number(local) }),
    ...(typeof desde === 'string' ? { desde } : {}),
    ...(typeof hasta === 'string' ? { hasta } : {}),
    ...(Object.keys(filtros).length === 0 ? {} : { filtros }),
  };
}

export function Descargar({ reporte, parametros }: Descarga) {
  const { cliente } = useApi();
  const { capacidadesDeEmpresa } = useSesion();
  const avisar = useAvisar();
  const ancla = useRef<HTMLSpanElement>(null);
  const [abierto, setAbierto] = useState(false);
  const [preparando, setPreparando] = useState(false);
  if (!capacidadesDeEmpresa.has('datos.exportar')) return null;

  const descargar = async ({ id, extension }: (typeof FORMATOS)[number]) => {
    setAbierto(false);
    setPreparando(true);
    try {
      const archivo = await cliente.descargar(
        RUTAS.exportaciones.ruta,
        pedidoDe({ reporte, ...(parametros === undefined ? {} : { parametros }) }, id),
      );
      guardarArchivo(archivo, `${reporte.replaceAll('_', '-')}-${hoyEnLima()}.${extension}`);
      avisar('bien', 'Tu archivo se descargó.');
    } catch (motivo) {
      const { campos, detalle } = comoProblema(motivo);
      avisar('mal', Object.values(campos)[0] ?? detalle);
    } finally {
      setPreparando(false);
    }
  };

  return (
    <span ref={ancla} className="ancla">
      <Boton
        icono={Download}
        abierto={abierto}
        motivo={preparando ? 'Preparando tu archivo' : null}
        onClick={() => {
          setAbierto(!abierto);
        }}
      >
        Descargar
      </Boton>
      {abierto && (
        <Flotante
          ancla={ancla}
          alCerrar={() => {
            setAbierto(false);
          }}
        >
          <div className="lista-panel">
            {FORMATOS.map((formato) => (
              <button
                key={formato.id}
                type="button"
                className="lista-opcion"
                onClick={() => {
                  void descargar(formato);
                }}
              >
                <formato.icono size={17} aria-hidden />
                {formato.nombre}
              </button>
            ))}
          </div>
        </Flotante>
      )}
    </span>
  );
}

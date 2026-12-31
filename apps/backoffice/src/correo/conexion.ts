export interface Conexion {
  modo: Modo;
  remitente: string;
  nombre: string;
  usuario: string | null;
  puerto: number | null;
  guardada_en: string;
  sirve: boolean;
}

export type Modo = 'api' | 'smtp';

export interface Vista {
  conexion: Conexion | null;
  mi_correo: string;
  detenidos: number;
}

export interface Envio {
  id: string;
  tipo: string;
  destino: string;
  estado: string;
  motivo: string | null;
  intentos: number;
  creado_en: string;
}

export const MODOS: readonly { valor: Modo; nombre: string; explica: string }[] = [
  {
    valor: 'api',
    nombre: 'Clave API (recomendada)',
    explica:
      'Evita enviar un aviso dos veces. La creas en Elastic Email, en Settings, Manage API Keys.',
  },
  {
    valor: 'smtp',
    nombre: 'Datos SMTP',
    explica:
      'Usuario y contraseña que creas en Elastic Email, en Settings, SMTP. No es la clave API.',
  },
];

export const PUERTOS = [587, 2525, 465].map((puerto) => ({
  valor: String(puerto),
  nombre: String(puerto),
}));

export const ESTADOS = [
  { valor: 'por_salir', nombre: 'Por salir', tono: 'acento' },
  { valor: 'enviado', nombre: 'Enviado', tono: 'bien' },
  { valor: 'fallido', nombre: 'No salió', tono: 'mal' },
  { valor: 'incierto', nombre: 'Sin confirmar', tono: 'atencion' },
];

const TIPOS: Record<string, string> = {
  acceso: 'Enlace de acceso',
  interesado: 'Nuevo interesado',
  local_sin_facturar: 'Local sin facturar',
  resumen_diario: 'Resumen del día',
};

export const nombreDeTipo = (tipo: string) => TIPOS[tipo] ?? 'Aviso';
export const nombreDeEstado = (estado: string) =>
  ESTADOS.find(({ valor }) => valor === estado)?.nombre ?? estado;
export const tonoDeEstado = (estado: string) =>
  ESTADOS.find(({ valor }) => valor === estado)?.tono ?? 'acento';

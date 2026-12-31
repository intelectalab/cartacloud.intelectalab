export const PLATOS = [
  { nombre: '1/4 de pollo', precio: 2100 },
  { nombre: '1/2 pollo', precio: 3800 },
  { nombre: 'Anticuchos', precio: 2600 },
  { nombre: 'Lomo saltado', precio: 3400 },
  { nombre: 'Yuca frita', precio: 1200 },
  { nombre: 'Chicha morada', precio: 1200 },
] as const;

export interface Linea {
  plato: number;
  cantidad: number;
}

interface Tira {
  numero: number;
  total: number;
  subida: boolean;
}

export interface EstadoDeCaja {
  conectado: boolean;
  cuenta: Linea[];
  tiras: Tira[];
  siguiente: number;
}

type Accion =
  { tipo: 'cable' } | { tipo: 'agregar'; plato: number } | { tipo: 'cobrar' } | { tipo: 'subir' };

const TIRAS_A_LA_VISTA = 6;
const CUENTA_NUEVA: Linea[] = [
  { plato: 0, cantidad: 2 },
  { plato: 5, cantidad: 1 },
];

export const estadoInicial: EstadoDeCaja = {
  conectado: true,
  cuenta: CUENTA_NUEVA,
  tiras: [],
  siguiente: 418,
};

export const totalDe = (cuenta: readonly Linea[]): number =>
  cuenta.reduce((suma, { plato, cantidad }) => suma + (PLATOS[plato]?.precio ?? 0) * cantidad, 0);

export function reducir(estado: EstadoDeCaja, accion: Accion): EstadoDeCaja {
  switch (accion.tipo) {
    case 'cable':
      return { ...estado, conectado: !estado.conectado };
    case 'agregar': {
      const esta = estado.cuenta.some(({ plato }) => plato === accion.plato);
      return {
        ...estado,
        cuenta: esta
          ? estado.cuenta.map((linea) =>
              linea.plato === accion.plato ? { ...linea, cantidad: linea.cantidad + 1 } : linea,
            )
          : [...estado.cuenta, { plato: accion.plato, cantidad: 1 }],
      };
    }
    case 'cobrar':
      if (estado.cuenta.length === 0) return estado;
      return {
        ...estado,
        cuenta: [{ plato: estado.siguiente % PLATOS.length, cantidad: 1 }],
        siguiente: estado.siguiente + 1,
        tiras: [
          ...estado.tiras,
          { numero: estado.siguiente, total: totalDe(estado.cuenta), subida: false },
        ].slice(-TIRAS_A_LA_VISTA),
      };
    case 'subir': {
      if (!estado.conectado) return estado;
      const quedan = estado.tiras.filter(({ subida }) => !subida);
      return {
        ...estado,
        tiras: quedan.map((tira, i) => (i === 0 ? { ...tira, subida: true } : tira)),
      };
    }
  }
}

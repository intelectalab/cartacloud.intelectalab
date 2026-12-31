import { CalculoInvalido } from '../calculo/calculo-invalido.ts';
import { multiplicar, sumar } from '../calculo/entero-exacto.ts';
import { cocienteEntero, dividirRedondeando } from '../calculo/redondeo.ts';
import { repartirSegunPesos } from './reparto.ts';

const MILESIMAS_POR_UNIDAD = 1000;
const PUNTOS_BASICOS_POR_ENTERO = 10000;
const UN_DIA_MS = 86_400_000;
const DOMINGO = 7;

export type TipoDePromocion = 'porcentaje' | 'monto' | 'nxm' | 'precio_fijo';

export interface ReglaDePromocion {
  readonly porcentajeBp: number | null;
  readonly montoCent: number | null;
  readonly lleva: number | null;
  readonly paga: number | null;
  readonly precioCent: number | null;
  readonly topeCent: number | null;
  readonly minimoCent: number | null;
  readonly productoIds: readonly number[];
  readonly categoriaIds: readonly number[];
  readonly canales: readonly string[];
  readonly dias: readonly number[];
  readonly horaDesde: string | null;
  readonly horaHasta: string | null;
}

export interface PromocionPorAplicar {
  readonly id: number;
  readonly tipo: TipoDePromocion;
  readonly desde: string;
  readonly hasta: string | null;
  readonly regla: ReglaDePromocion;
}

export interface LineaPromocionable {
  readonly productoId: number;
  readonly categoriaId: number;
  readonly precioUnitCent: number;
  readonly extrasCent: number;
  readonly cantidadMil: number;
  readonly descuentoManualCent: number;
  readonly agregadaEn: string;
}

export interface PromocionesAplicadas {
  readonly promociones: readonly { readonly promocionId: number; readonly descuentoCent: number }[];
  readonly lineas: readonly {
    readonly promocionId: number | null;
    readonly descuentoCent: number;
  }[];
}

interface Candidata extends LineaPromocionable {
  readonly posicion: number;
  readonly importeCent: number;
  readonly sinExtrasCent: number;
  readonly unidades: number;
}

type Descuentos = ReadonlyMap<number, number>;

export function aplicarPromociones(
  canal: string,
  lineas: readonly LineaPromocionable[],
  promociones: readonly PromocionPorAplicar[],
): PromocionesAplicadas {
  promociones.forEach(validarPromocion);
  const preparadas = lineas.map(preparar);
  if (preparadas.length === 0) {
    throw new CalculoInvalido('sin_lineas');
  }
  const consumo = sumar(
    ...preparadas.map(({ importeCent, descuentoManualCent }) => importeCent - descuentoManualCent),
  );
  let candidatas = promociones
    .filter(
      ({ regla }) =>
        consumo >= (regla.minimoCent ?? 0) &&
        (regla.canales.length === 0 || regla.canales.includes(canal)),
    )
    .sort((una, otra) => una.id - otra.id);
  let libres = preparadas.filter(({ descuentoManualCent }) => descuentoManualCent === 0);
  const aplicadas: { promocionId: number; descuentoCent: number }[] = [];
  const porLinea: { promocionId: number | null; descuentoCent: number }[] = preparadas.map(() => ({
    promocionId: null,
    descuentoCent: 0,
  }));
  for (
    let elegida = mejor(candidatas, libres);
    elegida !== null;
    elegida = mejor(candidatas, libres)
  ) {
    const { promocion, descuentos, totalCent } = elegida;
    aplicadas.push({ promocionId: promocion.id, descuentoCent: totalCent });
    descuentos.forEach((descuentoCent, posicion) => {
      porLinea[posicion] = { promocionId: promocion.id, descuentoCent };
    });
    libres = libres.filter(({ posicion }) => !descuentos.has(posicion));
    candidatas = candidatas.filter(({ id }) => id !== promocion.id);
  }
  return { promociones: aplicadas, lineas: porLinea };
}

export function promocionRigeEn(
  { desde, hasta, regla }: PromocionPorAplicar,
  momento: string,
): boolean {
  if (momento < desde || (hasta !== null && momento >= hasta)) return false;
  const [fecha = '', reloj = ''] = momento.split('T');
  const hora = reloj.slice(0, 'hh:mm'.length);
  let dia = Date.parse(`${fecha}T00:00:00Z`);
  const { horaDesde, horaHasta } = regla;
  if (horaDesde !== null && horaHasta !== null) {
    const pasaMedianoche = horaDesde >= horaHasta;
    const enHora = pasaMedianoche
      ? hora >= horaDesde || hora < horaHasta
      : hora >= horaDesde && hora < horaHasta;
    if (!enHora) return false;
    if (pasaMedianoche && hora < horaHasta) dia -= UN_DIA_MS;
  }
  return regla.dias.length === 0 || regla.dias.includes(new Date(dia).getUTCDay() || DOMINGO);
}

function validarPromocion({ tipo, regla }: PromocionPorAplicar): void {
  const porcentaje = regla.porcentajeBp ?? 0;
  const paga = regla.paga ?? 0;
  const valida = {
    porcentaje: porcentaje > 0 && porcentaje <= PUNTOS_BASICOS_POR_ENTERO,
    monto: (regla.montoCent ?? 0) > 0,
    nxm: paga > 0 && (regla.lleva ?? 0) > paga,
    precio_fijo: regla.precioCent !== null && regla.precioCent >= 0,
  }[tipo];
  const topeValido = regla.topeCent === null || regla.topeCent > 0;
  if (!valida || !topeValido || (regla.horaDesde === null) !== (regla.horaHasta === null)) {
    throw new CalculoInvalido('promocion_invalida');
  }
}

function preparar(linea: LineaPromocionable, posicion: number): Candidata {
  const { precioUnitCent, extrasCent, cantidadMil, descuentoManualCent } = linea;
  if (cantidadMil <= 0) {
    throw new CalculoInvalido('cantidad_invalida');
  }
  if (
    precioUnitCent < 0 ||
    extrasCent < 0 ||
    descuentoManualCent < 0 ||
    extrasCent > precioUnitCent
  ) {
    throw new CalculoInvalido('importe_negativo');
  }
  const importeCent = dividirRedondeando(
    multiplicar(precioUnitCent, cantidadMil),
    MILESIMAS_POR_UNIDAD,
  );
  if (descuentoManualCent > importeCent) {
    throw new CalculoInvalido('descuento_excede_importe');
  }
  return {
    ...linea,
    posicion,
    importeCent,
    sinExtrasCent: precioUnitCent - extrasCent,
    unidades:
      cantidadMil % MILESIMAS_POR_UNIDAD === 0
        ? cocienteEntero(cantidadMil, MILESIMAS_POR_UNIDAD)
        : 0,
  };
}

function mejor(
  candidatas: readonly PromocionPorAplicar[],
  libres: readonly Candidata[],
): { promocion: PromocionPorAplicar; descuentos: Descuentos; totalCent: number } | null {
  let elegida: ReturnType<typeof mejor> = null;
  for (const promocion of candidatas) {
    const alcanzadas = libres.filter(
      (linea) => alcanza(promocion.regla, linea) && promocionRigeEn(promocion, linea.agregadaEn),
    );
    const descuentos = descontar(promocion, alcanzadas);
    const totalCent = sumar(...descuentos.values());
    if (totalCent > (elegida?.totalCent ?? 0)) elegida = { promocion, descuentos, totalCent };
  }
  return elegida;
}

function alcanza(
  { productoIds, categoriaIds }: ReglaDePromocion,
  { productoId, categoriaId }: Candidata,
): boolean {
  return (
    (productoIds.length === 0 && categoriaIds.length === 0) ||
    productoIds.includes(productoId) ||
    categoriaIds.includes(categoriaId)
  );
}

function descontar({ tipo, regla }: PromocionPorAplicar, lineas: readonly Candidata[]): Descuentos {
  const enteras = lineas.filter(({ unidades }) => unidades > 0);
  const descuentos = {
    porcentaje: () =>
      new Map(
        lineas.map(({ posicion, importeCent }) => [
          posicion,
          dividirRedondeando(
            multiplicar(importeCent, regla.porcentajeBp ?? 0),
            PUNTOS_BASICOS_POR_ENTERO,
          ),
        ]),
      ),
    monto: () =>
      repartir(
        regla.montoCent ?? 0,
        new Map(lineas.map(({ posicion, importeCent }) => [posicion, importeCent])),
      ),
    nxm: () => regalar(regla.lleva ?? 1, regla.paga ?? 1, enteras),
    precio_fijo: () =>
      new Map(
        enteras.map(({ posicion, sinExtrasCent, unidades }) => [
          posicion,
          multiplicar(Math.max(0, sinExtrasCent - (regla.precioCent ?? 0)), unidades),
        ]),
      ),
  }[tipo]();
  return regla.topeCent === null ? descuentos : repartir(regla.topeCent, descuentos);
}

function repartir(montoCent: number, pesos: Descuentos): Descuentos {
  const valores = [...pesos.values()];
  const partes = repartirSegunPesos(Math.min(montoCent, sumar(...valores)), valores);
  return new Map([...pesos.keys()].map((posicion, orden) => [posicion, partes[orden] ?? 0]));
}

function regalar(lleva: number, paga: number, lineas: readonly Candidata[]): Descuentos {
  const unidades = sumar(...lineas.map((linea) => linea.unidades));
  let gratis = cocienteEntero(unidades, lleva) * (lleva - paga);
  const descuentos = new Map(lineas.map(({ posicion }) => [posicion, 0]));
  for (const linea of [...lineas].sort((una, otra) => una.sinExtrasCent - otra.sinExtrasCent)) {
    const suyas = Math.min(gratis, linea.unidades);
    descuentos.set(linea.posicion, multiplicar(linea.sinExtrasCent, suyas));
    gratis -= suyas;
  }
  return descuentos;
}

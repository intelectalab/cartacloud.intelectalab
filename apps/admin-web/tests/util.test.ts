import { describe, expect, it } from 'vitest';
import { hayCambios } from '../src/util/cambios';
import { contiene, normalizar } from '../src/util/texto';
import { fechaCorta, numero, porcentaje, soles } from '../src/util/formato';
import { diasDelMes, hoyEnLima, rangoDe, sumarDias } from '../src/util/fechas';
import { conVocabulario } from '../src/marca/vocabulario';

describe('búsqueda sin tildes', () => {
  it('ignora tildes, mayúsculas y espacios de más', () => {
    expect(normalizar('  ANULACIÓN   de Ítem ')).toBe('anulacion de item');
    expect(contiene('Anulación de ítem', 'anulacion')).toBe(true);
    expect(contiene('Papa a la huancaína', 'HUANCAINA papa')).toBe(true);
    expect(contiene('Papa a la huancaína', 'pollo')).toBe(false);
  });

  it('una búsqueda vacía encuentra todo', () => {
    expect(contiene('Caja', '   ')).toBe(true);
  });

  it('distingue la eñe de la ene', () => {
    expect(contiene('Piña', 'pina')).toBe(true);
    expect(contiene('Pina', 'piña')).toBe(false);
  });
});

describe('cambios sin guardar', () => {
  const inicial = { nombre: 'Surco', metas: { laboral: 1900 }, dias: [1, 2], nota: undefined };

  it('no hay cambios si los valores son iguales', () => {
    expect(hayCambios(inicial, { ...inicial, metas: { laboral: 1900 }, dias: [1, 2] })).toBe(false);
    expect(hayCambios(inicial, { nombre: 'Surco', metas: { laboral: 1900 }, dias: [1, 2] })).toBe(
      false,
    );
  });

  it('detecta cambios en cualquier nivel', () => {
    expect(hayCambios(inicial, { ...inicial, nombre: 'Lince' })).toBe(true);
    expect(hayCambios(inicial, { ...inicial, metas: { laboral: 2000 } })).toBe(true);
    expect(hayCambios(inicial, { ...inicial, dias: [2, 1] })).toBe(true);
    expect(hayCambios(inicial, { ...inicial, dias: [1] })).toBe(true);
    expect(hayCambios('', null)).toBe(true);
  });
});

describe('formato', () => {
  it('muestra céntimos como soles sin perder ninguno', () => {
    expect(soles(0)).toBe('S/ 0.00');
    expect(soles(5)).toBe('S/ 0.05');
    expect(soles(123456789)).toBe('S/ 1,234,567.89');
    expect(soles(-1905)).toBe('-S/ 19.05');
    expect(soles(9007199254740991)).toBe('S/ 90,071,992,547,409.91');
  });

  it('muestra puntos básicos y milésimas', () => {
    expect(porcentaje(1050)).toBe('10.5\u00a0%');
    expect(porcentaje(1500)).toBe('15\u00a0%');
    expect(porcentaje(-25)).toBe('-0.25\u00a0%');
    expect(numero(1842000)).toBe('1,842');
    expect(numero(1500)).toBe('1.5');
  });

  it('muestra fechas en la zona del local', () => {
    expect(fechaCorta('2026-12-06T01:31:00Z')).toBe('05/12/2026 20:31');
    expect(fechaCorta('2026-12-05')).toBe('05/12/2026');
  });
});

describe('fechas', () => {
  it('usa el día de Lima, no el de UTC', () => {
    expect(hoyEnLima(new Date('2026-12-31T03:00:00Z'))).toBe('2026-12-30');
  });

  it('suma días y arma los periodos', () => {
    expect(sumarDias('2027-01-01', -1)).toBe('2026-12-31');
    expect(rangoDe('hoy', '2026-12-30')).toEqual({ desde: '2026-12-30', hasta: '2026-12-30' });
    expect(rangoDe('7d', '2026-12-30')).toEqual({ desde: '2026-12-24', hasta: '2026-12-30' });
    expect(rangoDe('mes', '2026-12-30')).toEqual({ desde: '2026-12-01', hasta: '2026-12-30' });
    expect(rangoDe('2026-11-01_2026-11-15', '2026-12-30')).toEqual({
      desde: '2026-11-01',
      hasta: '2026-11-15',
    });
    expect(rangoDe('cualquiera', '2026-12-30')).toEqual(rangoDe('hoy', '2026-12-30'));
    expect(rangoDe('2026-13-40_2026-99-99', '2026-12-30')).toEqual(rangoDe('hoy', '2026-12-30'));
  });

  it('arma el mes empezando en lunes', () => {
    const dias = diasDelMes('2026-12');
    expect(dias).toHaveLength(35);
    expect(dias[0]).toBe('2026-11-30');
    expect(dias.at(-1)).toBe('2027-01-03');
  });
});

describe('vocabulario', () => {
  it('respeta el género y el número', () => {
    const texto = '{El cliente} pide. Avisa {al cliente}. Sin {clientes}: {un cliente}.';
    expect(conVocabulario(texto, 'cliente')).toBe(
      'El cliente pide. Avisa al cliente. Sin clientes: un cliente.',
    );
    expect(conVocabulario(texto, 'comensal')).toBe(
      'El comensal pide. Avisa al comensal. Sin comensales: un comensal.',
    );
  });
});

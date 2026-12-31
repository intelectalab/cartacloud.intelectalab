import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { Anillo } from '../src/graficos/Anillo';
import { Contador } from '../src/graficos/Contador';
import { Serie } from '../src/graficos/Serie';
import { soles } from '../src/util/formato';

const PUNTOS = [100, 400, 200].map((valor, i) => ({
  nombre: `Día ${String(i + 1)}`,
  etiqueta: String(i + 1),
  valor,
  texto: soles(valor),
}));

describe('gráfico de serie', () => {
  it.each(['columnas', 'linea'] as const)('%s responde al cursor y al teclado', (forma) => {
    render(<Serie nombre="Venta" forma={forma} puntos={PUNTOS} />);
    const lienzo = screen.getByRole('group');
    lienzo.getBoundingClientRect = () => new DOMRect(0, 0, 300, 100);
    fireEvent.pointerMove(lienzo, { clientX: 150 });
    expect(screen.getByRole('status').textContent).toBe('Día 2S/ 4.00');
    fireEvent.keyDown(lienzo, { key: 'ArrowRight' });
    expect(screen.getByRole('status').textContent).toBe('Día 3S/ 2.00');
    fireEvent.pointerLeave(lienzo);
    expect(screen.queryByRole('status')).toBeNull();
    expect(screen.getAllByRole('row')).toHaveLength(3);
  });
});

describe('anillo', () => {
  it('junta lo pequeño en Otros y muestra el valor de la parte elegida', async () => {
    const partes = [50, 20, 10, 8, 6, 4, 2].map((valor, i) => ({
      nombre: `Medio ${String(i + 1)}`,
      valor: valor * 100,
    }));
    render(<Anillo nombre="Pagos" centro="Cobrado" partes={partes} formato={soles} />);
    const filas = screen.getAllByRole('listitem');
    expect(filas).toHaveLength(6);
    expect(filas.at(-1)?.textContent).toContain('Otros6\u00a0%');
    await userEvent.setup().hover(filas[0] as HTMLElement);
    expect(document.querySelector('.anillo-centro')?.textContent).toBe('S/ 50.00Medio 1');
  });
});

describe('contador', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('sin animaciones muestra el valor final desde el inicio', () => {
    vi.stubGlobal('matchMedia', () => ({ matches: true }));
    render(<Contador valor={12345} formato={soles} />);
    expect(document.querySelector('[aria-hidden]')?.textContent).toBe('S/ 123.45');
  });

  it('termina en el valor exacto', async () => {
    vi.stubGlobal('matchMedia', () => ({ matches: false }));
    render(<Contador valor={12345} formato={soles} />);
    await vi.waitFor(
      () => {
        expect(document.querySelector('[aria-hidden]')?.textContent).toBe('S/ 123.45');
      },
      { timeout: 3000 },
    );
  });
});

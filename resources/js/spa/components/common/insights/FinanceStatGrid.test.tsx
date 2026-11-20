// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { FinanceStatGrid } from './FinanceStatGrid';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('FinanceStatGrid', () => {
  it('lays three cards in a row, and lets the last span two columns below 1024px', async () => {
    (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    cleanup = () => {
      root.unmount();
      container.remove();
    };

    await act(async () => {
      root.render(
        <FinanceStatGrid>
          <i />
          <i />
          <i />
        </FinanceStatGrid>,
      );
    });

    const grid = container.querySelector('[data-slot="finance-stat-grid"]');
    expect(grid?.children).toHaveLength(3);
    expect(grid?.className).toContain('grid-cols-3');
    expect(grid?.className).toContain('max-lg:[&>:last-child]:col-span-2');
    expect(grid?.className).toContain('max-sm:grid-cols-1');
  });
});

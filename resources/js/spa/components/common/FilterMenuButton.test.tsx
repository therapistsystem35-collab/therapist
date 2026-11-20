// @vitest-environment jsdom
import { createRef } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FilterMenuButton } from './FilterMenuButton';

describe('FilterMenuButton', () => {
  it('shows the label, is named by aria-label and runs onClick', async () => {
    const onClick = vi.fn();
    const page = await renderPage(
      <FilterMenuButton aria-label="Period, date range, and currency" onClick={onClick}>
        Monthly
      </FilterMenuButton>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'Period, date range, and currency');

    expect(button?.textContent).toBe('Monthly');
    expect(button?.getAttribute('type')).toBe('button');
    expect(button?.getAttribute('data-active')).toBeNull();
    await press(button);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('wears the tint when a range is active and forwards its ref', async () => {
    const ref = createRef<HTMLButtonElement>();
    const page = await renderPage(
      <FilterMenuButton ref={ref} active aria-expanded="false">
        Custom range
      </FilterMenuButton>,
      { panel: null },
    );
    const button = byRole(page.root, 'button', 'Custom range');

    expect(button?.getAttribute('data-active')).toBe('true');
    expect(button?.className).toContain('bg-primary-soft');
    expect(ref.current).toBe(button);
    expect(button?.getAttribute('aria-expanded')).toBe('false');
  });
});

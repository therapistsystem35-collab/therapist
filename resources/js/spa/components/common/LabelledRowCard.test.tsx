// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { LabelledRowCard } from './LabelledRowCard';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('LabelledRowCard', () => {
  it('names every value by its column and ends with the actions', async () => {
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
        <LabelledRowCard
          fields={[{ label: 'Date', value: 'Nov 02, 2026' }, { label: 'Credit', value: '+$50.00' }]}
          actions={<button type="button">Edit</button>}
        />,
      );
    });

    const card = container.querySelector('[role="listitem"]');
    expect(card?.textContent).toBe('DateNov 02, 2026Credit+$50.00Edit');
    expect(card?.lastElementChild?.querySelector('button')).not.toBeNull();
  });
});

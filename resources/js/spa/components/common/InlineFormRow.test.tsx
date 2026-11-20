// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { InlineFormRow } from './InlineFormRow';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('InlineFormRow', () => {
  it('keeps the fields in order with the action as the last cell', async () => {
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
        <InlineFormRow action={<button type="submit">Save</button>}>
          <input aria-label="Type" />
          <input aria-label="Category" />
        </InlineFormRow>,
      );
    });

    const row = container.querySelector('[data-slot="inline-form-row"]');
    const cells = [...(row?.children ?? [])];
    expect(cells).toHaveLength(3);
    expect(cells[0].getAttribute('aria-label')).toBe('Type');
    expect(cells[2].textContent).toBe('Save');
  });
});

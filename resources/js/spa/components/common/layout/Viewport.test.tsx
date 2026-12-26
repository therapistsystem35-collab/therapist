// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, describe, expect, it } from 'vitest';
import { Viewport } from './Viewport';

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

describe('Viewport', () => {
  it('keeps both twins in the DOM and switches only their display', async () => {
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
        <>
          <Viewport only="wide"><button type="button">Form</button></Viewport>
          <Viewport only="narrow"><button type="button">Open</button></Viewport>
        </>,
      );
    });

    const [wide, narrow] = [...container.children];
    expect(wide.className).toContain('hidden');
    expect(wide.className).toContain('lg:contents');
    expect(narrow.className).toContain('lg:hidden');
    expect(container.querySelectorAll('button')).toHaveLength(2);
  });
});

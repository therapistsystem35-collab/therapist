// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TabPanelFade } from './TabPanelFade';

let root: Root;
let container: HTMLElement;

beforeEach(() => {
  vi.useFakeTimers();
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  container = document.createElement('div');
  document.body.append(container);
  root = createRoot(container);
});

afterEach(() => {
  act(() => root.unmount());
  container.remove();
  vi.useRealTimers();
});

const render = (key: string) => act(async () => {
  root.render(<TabPanelFade viewKey={key}><span>{key} panel</span></TabPanelFade>);
});

describe('TabPanelFade', () => {
  it('fades the old panel out, then swaps in the new one', async () => {
    await render('sessions');
    await render('analytics');

    const slot = () => container.querySelector('[data-slot="tab-panel-fade"]');
    expect(slot()?.getAttribute('data-phase')).toBe('leaving');
    expect(container.textContent).toBe('sessions panel');

    await act(async () => {
      vi.advanceTimersByTime(170);
    });
    expect(container.textContent).toBe('analytics panel');
    expect(slot()?.getAttribute('data-phase')).not.toBe('leaving');
  });
});

// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { SEARCH_DEBOUNCE_MS, useDebouncedValue } from './useDebouncedValue';

let root: Root;
let container: HTMLElement;
let shown: string;
let settleNow: (next: string) => void;
const settled = vi.fn<(next: string) => void>();

function Harness({ value, report }: { value: string; report: (state: [string, (next: string) => void]) => void }) {
  report(useDebouncedValue(value, settled));
  return null;
}

function render(value: string) {
  act(() => root.render(<Harness value={value} report={([debounced, now]) => { shown = debounced; settleNow = now; }} />));
}

beforeEach(() => {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  vi.useFakeTimers();
  settled.mockClear();
  container = document.body.appendChild(document.createElement('div'));
  root = createRoot(container);
});

afterEach(() => {
  act(() => root.unmount());
  container.remove();
  vi.useRealTimers();
});

describe('useDebouncedValue', () => {
  it('waits for typing to stop, then settles once on the last value', () => {
    render('');
    render('a');
    act(() => vi.advanceTimersByTime(SEARCH_DEBOUNCE_MS - 1));
    render('ab');
    act(() => vi.advanceTimersByTime(SEARCH_DEBOUNCE_MS - 1));

    expect(shown).toBe('');
    expect(settled).not.toHaveBeenCalled();

    act(() => vi.advanceTimersByTime(1));

    expect(shown).toBe('ab');
    expect(settled).toHaveBeenCalledTimes(1);
    expect(settled).toHaveBeenCalledWith('ab');
  });

  it('does not settle when the value comes back before the wait ends', () => {
    render('');
    render('a');
    render('');
    act(() => vi.advanceTimersByTime(SEARCH_DEBOUNCE_MS));

    expect(settled).not.toHaveBeenCalled();
  });

  it('applies a cleared search at once without calling onSettle', () => {
    render('ab');
    render('');
    act(() => settleNow(''));

    expect(shown).toBe('');
    act(() => vi.advanceTimersByTime(SEARCH_DEBOUNCE_MS));
    expect(settled).not.toHaveBeenCalled();
  });
});

// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FilterBar, type FilterBarProps } from './FilterBar';

function Harness({ onChange, debounceMs, ...bar }: Omit<FilterBarProps, 'search'> & { onChange: (value: string) => void; debounceMs?: number }) {
  const [q, setQ] = useState('');
  return (
    <>
      <FilterBar {...bar} search={{ value: q, placeholder: 'Search people', debounceMs, onChange: (value) => { setQ(value); onChange(value); } }} />
      <button type="button" onClick={() => setQ('zzz')}>Set from outside</button>
    </>
  );
}

const box = (page: { root: HTMLElement }) => byRole(page.root, 'textbox', 'Search people') as HTMLInputElement;

describe('FilterBar: immediate mode', () => {
  it('waits for a pause in typing before it reports the search, and reports it once', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} debounceMs={40} />, { panel: null });

    await typeInto(box(page), 'a');
    await typeInto(box(page), 'ab');
    expect(onChange).not.toHaveBeenCalled();

    await waitFor(() => onChange.mock.calls.length > 0, 'the debounced search');
    expect(onChange.mock.calls).toEqual([['ab']]);
  });

  it('sends the search at once on Enter', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} debounceMs={5000} />, { panel: null });

    await typeInto(box(page), 'noor');
    await key(box(page), 'Enter');

    expect(onChange.mock.calls).toEqual([['noor']]);
  });

  it('takes a value the page sets from outside, but not the echo of what it just sent', async () => {
    const page = await renderPage(<Harness onChange={() => undefined} debounceMs={20} />, { panel: null });

    await typeInto(box(page), 'abc');
    await waitFor(() => box(page).value === 'abc', 'the typed text');
    await typeInto(box(page), 'abcd');
    expect(box(page).value).toBe('abcd');

    await waitFor(() => box(page).value === 'abcd', 'the text after the echo');
    await press(byRole(page.root, 'button', 'Set from outside'));
    expect(box(page).value).toBe('zzz');
  });

  it('drops text that was typed but not yet sent when Clear is pressed, so it never comes back', async () => {
    const onChange = vi.fn();
    const onClear = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} onClear={onClear} active debounceMs={30} />, { panel: null });

    await typeInto(box(page), 'draft');
    await press(byRole(page.root, 'button', 'Clear'));
    expect(onClear).toHaveBeenCalledTimes(1);
    expect(box(page).value).toBe('');

    await new Promise((resolve) => setTimeout(resolve, 80));
    expect(onChange).not.toHaveBeenCalled();
  });

  it('shows no Apply button, and Clear only while something is filtered', async () => {
    const onClear = vi.fn();
    const page = await renderPage(<Harness onChange={() => undefined} active onClear={onClear} />, { panel: null });

    expect(byRole(page.root, 'button', 'Apply')).toBeNull();
    await press(byRole(page.root, 'button', 'Clear'));
    expect(onClear).toHaveBeenCalledTimes(1);
    page.unmount();

    const idle = await renderPage(<Harness onChange={() => undefined} onClear={onClear} />, { panel: null });
    expect(byRole(idle.root, 'button', 'Clear')).toBeNull();
  });
});

describe('FilterBar: apply mode', () => {
  it('only updates the draft while typing, and applies on the button and on Enter', async () => {
    const onChange = vi.fn();
    const onApply = vi.fn();
    const page = await renderPage(<Harness onChange={onChange} onApply={onApply} />, { panel: null });

    await typeInto(box(page), 'noor');
    expect(onChange.mock.calls).toEqual([['noor']]);
    expect(onApply).not.toHaveBeenCalled();

    await press(byRole(page.root, 'button', 'Apply'));
    await key(box(page), 'Enter');
    expect(onApply).toHaveBeenCalledTimes(2);
  });

  it('holds Apply and Clear while the list is fetching', async () => {
    const page = await renderPage(<Harness onChange={() => undefined} onApply={() => undefined} onClear={() => undefined} active busy />, { panel: null });

    expect((byRole(page.root, 'button', 'Apply') as HTMLButtonElement).disabled).toBe(true);
    expect((byRole(page.root, 'button', 'Clear') as HTMLButtonElement).disabled).toBe(true);
  });
});

describe('FilterBar: more filters', () => {
  it('opens the rest of the filters in a popover on desktop, with the count on the button', async () => {
    const page = await renderPage(<Harness onChange={() => undefined} more={<p>Plan filter</p>} moreCount={2} />, { panel: null });

    expect(hasText(page.root, 'Plan filter')).toBe(false);
    await press(byRole(page.root, 'button', 'More filters (2)'));
    await waitFor(() => hasText(page.root, 'Plan filter'), 'the popover');
    expect(byRole(page.root, 'dialog', 'Filters')).not.toBeNull();
  });

  it('opens them in a drawer on a phone', async () => {
    const width = window.innerWidth;
    Object.defineProperty(window, 'innerWidth', { value: 500, configurable: true });
    try {
      const page = await renderPage(<Harness onChange={() => undefined} more={<p>Plan filter</p>} />, { panel: null });

      await press(byRole(page.root, 'button', 'More filters'));
      const drawer = await waitFor(() => byRole(page.root, 'dialog', 'Filters'), 'the drawer');
      expect(hasText(drawer, 'Plan filter')).toBe(true);
      expect(allByRole(page.root, 'button', 'Close').length).toBeGreaterThan(0);
    } finally {
      Object.defineProperty(window, 'innerWidth', { value: width, configurable: true });
    }
  });
});

// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, key, typeInto } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { SearchInput } from './SearchInput';

function Harness({ variant, onSubmit }: { variant?: 'default' | 'record'; onSubmit?: () => void }) {
  const [value, setValue] = useState('');
  return (
    <>
      <SearchInput value={value} placeholder="Search by case title…" onChange={setValue} onSubmit={onSubmit} variant={variant} />
      <output>{value}</output>
    </>
  );
}

describe('SearchInput', () => {
  it('reports what is typed and submits on Enter', async () => {
    const submitted = vi.fn();
    const page = await renderPage(<Harness onSubmit={submitted} />, { panel: null });
    const box = byRole(page.root, 'textbox', 'Search by case title…') ?? byRole(page.root, 'searchbox', 'Search by case title…');

    await typeInto(box, 'knee');
    expect(page.root.querySelector('output')?.textContent).toBe('knee');
    await key(box, 'Enter');
    expect(submitted).toHaveBeenCalledTimes(1);
  });

  it('keeps the same field in the record look, named by its placeholder, without autocomplete', async () => {
    const page = await renderPage(<Harness variant="record" />, { panel: null });
    const box = (byRole(page.root, 'textbox', 'Search by case title…') ?? byRole(page.root, 'searchbox', 'Search by case title…')) as HTMLInputElement;

    expect(box.type).toBe('search');
    expect(box.getAttribute('autocomplete')).toBe('off');
    expect(page.root.querySelector('[data-variant="record"]')?.contains(box)).toBe(true);
    await typeInto(box, 'ank');
    expect(page.root.querySelector('output')?.textContent).toBe('ank');
  });
});

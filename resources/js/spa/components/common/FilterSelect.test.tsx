// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byLabel, choose, textOf } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { FilterSelect } from './FilterSelect';
import { Toolbar } from './layout/Toolbar';

const options = [
  { value: '', label: 'All statuses' },
  { value: 'active', label: 'Active' },
];

describe('FilterSelect', () => {
  it('keeps its label as the accessible name in compact mode', async () => {
    const onChange = vi.fn();
    const page = await renderPage(
      <Toolbar compact filters={<FilterSelect compact label="Status" value="" options={options} onChange={onChange} />} />,
      { panel: null },
    );

    const select = byLabel(page.root, 'Status');
    expect(select?.tagName).toBe('SELECT');
    await choose(select, 'active');
    expect(onChange).toHaveBeenCalledWith('active');
  });

  it('names an unlabelled select with the generic filter label', async () => {
    const page = await renderPage(<FilterSelect value="" options={options} onChange={() => undefined} />, { panel: null });

    expect(byLabel(page.root, 'Filter')?.tagName).toBe('SELECT');
  });

  it('shows valuePrefix before the chosen value on the closed select, not in the options', async () => {
    const onChange = vi.fn();
    const page = await renderPage(
      <FilterSelect compact label="Status" valuePrefix="Status" value="active" options={options} onChange={onChange} />,
      { panel: null },
    );

    const select = byLabel(page.root, 'Status') as HTMLSelectElement;
    expect(textOf(select.closest('[data-slot="native-select-wrapper"]')?.previousElementSibling)).toBe('Status:');
    expect(select.selectedOptions[0]?.textContent).toBe('Active');
    expect(Array.from(select.options).map((option) => option.textContent)).toEqual(['All statuses', 'Active']);
    await choose(select, '');
    expect(onChange).toHaveBeenCalledWith('');
  });

  it('shows no prefix when valuePrefix is not given', async () => {
    const page = await renderPage(<FilterSelect label="Status" value="" options={options} onChange={() => undefined} />, { panel: null });

    expect(page.root.textContent).not.toContain(':');
  });

  it('marks the select active only when the value is not the default option', async () => {
    const page = await renderPage(
      <>
        <FilterSelect label="Plain" defaultValue="" value="" options={options} onChange={() => undefined} />
        <FilterSelect label="Picked" defaultValue="" value="active" options={options} onChange={() => undefined} />
        <FilterSelect compact label="Prefixed" valuePrefix="Status" defaultValue="" value="active" options={options} onChange={() => undefined} />
      </>,
      { panel: null },
    );

    expect(byLabel(page.root, 'Plain')?.hasAttribute('data-active')).toBe(false);
    expect(byLabel(page.root, 'Picked')?.hasAttribute('data-active')).toBe(true);
    expect(byLabel(page.root, 'Prefixed')?.closest('[data-active]')).not.toBeNull();
  });
});

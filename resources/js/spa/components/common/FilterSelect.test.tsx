// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { byLabel, choose } from '@/test/dom';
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
});

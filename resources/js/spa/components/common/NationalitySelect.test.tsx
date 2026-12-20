// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import type { PhoneCountryOption } from '@/lib/phone';
import { allByRole, byRole, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { NationalitySelect } from './NationalitySelect';

const options: (PhoneCountryOption & { pinned?: boolean })[] = [
  { iso: 'FR', name: 'French', dial: '33', flag: '' },
  { iso: 'LB', name: 'Lebanese', dial: '961', flag: '', pinned: true },
  { iso: 'SY', name: 'Syrian', dial: '963', flag: '' },
];

async function openList(root: HTMLElement) {
  await press(byRole(root, 'combobox'));
  return waitFor(() => byRole(root, 'combobox', 'Search'), 'the search box');
}

describe('NationalitySelect', () => {
  it('shows the stored name, matched by name or ISO code in any case', async () => {
    const byName = await renderPage(<NationalitySelect id="nationality" options={options} value=" lebanese " onChange={() => undefined} />);
    expect(byRole(byName.root, 'combobox')?.textContent).toBe('Lebanese');
    byName.unmount();

    const byIso = await renderPage(<NationalitySelect id="nationality" options={options} value="sy" onChange={() => undefined} />);
    expect(byRole(byIso.root, 'combobox')?.textContent).toBe('Syrian');
    byIso.unmount();

    const unknown = await renderPage(<NationalitySelect id="nationality" options={options} value="Martian" onChange={() => undefined} placeholder="Choose nationality" />);
    expect(byRole(unknown.root, 'combobox')?.textContent).toBe('Choose nationality');
  });

  it('lists the pinned nationality first, searches by name and stores the name', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<NationalitySelect id="nationality" options={options} value="" onChange={onChange} />);
    const search = await openList(page.root);

    expect(allByRole(page.root, 'option').map((option) => option.textContent)).toEqual(['Lebanese', 'French', 'Syrian']);
    await typeInto(search, 'syr');
    await press(byRole(page.root, 'option', 'Syrian'));

    expect(onChange).toHaveBeenCalledWith('Syrian');
  });
});

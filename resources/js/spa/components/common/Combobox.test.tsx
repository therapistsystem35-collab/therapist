// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { Combobox, type ComboboxProps } from './Combobox';

type Patient = { id: string; name: string; phone: string; favourite?: boolean };

const patients: Patient[] = [
  { id: 'p1', name: 'Rana Haddad', phone: '70 123 456' },
  { id: 'p2', name: 'Omar Khalil', phone: '71 987 654', favourite: true },
  { id: 'p3', name: 'Lina Saab', phone: '03 555 111' },
];

function Picker(props: Partial<ComboboxProps<Patient>> & { onPick?: (patient: Patient) => void }) {
  const [value, setValue] = useState(props.value ?? '');
  return (
    <Combobox<Patient>
      options={patients}
      getKey={(patient) => patient.id}
      matches={(patient, query) => patient.name.toLowerCase().includes(query) || patient.phone.includes(query)}
      renderValue={(patient) => patient.name}
      renderOption={(patient) => patient.name}
      placeholder="Pick a patient"
      searchPlaceholder="Search patients"
      aria-label="Patient"
      {...props}
      value={value}
      onChange={(patient) => {
        setValue(patient.id);
        props.onPick?.(patient);
      }}
    />
  );
}

async function openList(root: HTMLElement) {
  await press(byRole(root, 'combobox', 'Patient'));
  return waitFor(() => byRole(root, 'combobox', 'Search patients'), 'the search box');
}

function optionNames(root: HTMLElement): string[] {
  return allByRole(root, 'option').map((option) => option.textContent ?? '');
}

describe('Combobox', () => {
  it('shows the placeholder, then the picked option on the trigger, and closes', async () => {
    const onPick = vi.fn();
    const page = await renderPage(<Picker onPick={onPick} />);
    expect(byRole(page.root, 'combobox', 'Patient')?.getAttribute('aria-expanded')).toBe('false');
    expect(hasText(page.root, 'Pick a patient')).toBe(true);

    await openList(page.root);
    await press(byRole(page.root, 'option', 'Lina Saab'));

    expect(onPick).toHaveBeenCalledWith(patients[2]);
    expect(byRole(page.root, 'listbox')).toBeNull();
    expect(byRole(page.root, 'combobox', 'Patient')?.textContent).toBe('Lina Saab');
  });

  it('filters with its own rule and says when nothing matches', async () => {
    const page = await renderPage(<Picker />);
    const search = await openList(page.root);

    await typeInto(search, '  98 ');
    expect(optionNames(page.root)).toEqual(['Omar Khalil']);

    await typeInto(search, 'zzz');
    expect(optionNames(page.root)).toEqual([]);
    expect(hasText(page.root, 'No results')).toBe(true);
  });

  it('lists pinned options first while the search is empty', async () => {
    const page = await renderPage(<Picker isPinned={(patient) => patient.favourite === true} />);
    const search = await openList(page.root);

    expect(optionNames(page.root)).toEqual(['Omar Khalil', 'Rana Haddad', 'Lina Saab']);
    await typeInto(search, 'a');
    expect(optionNames(page.root)).toEqual(['Rana Haddad', 'Omar Khalil', 'Lina Saab']);
  });

  it('picks the highlighted option with Enter', async () => {
    const onPick = vi.fn();
    const page = await renderPage(<Picker onPick={onPick} />);
    const search = await openList(page.root);

    await typeInto(search, 'omar');
    await key(search, 'Enter');
    expect(onPick).toHaveBeenCalledWith(patients[1]);
  });

  it('reports every search for a server search, and reads loading while it runs', async () => {
    const onQueryChange = vi.fn();
    const page = await renderPage(<Picker options={[]} matches={undefined} onQueryChange={onQueryChange} loading />);
    const search = await openList(page.root);

    await typeInto(search, 'ra');
    expect(onQueryChange).toHaveBeenLastCalledWith('ra');
    expect(hasText(page.root, 'Searching…')).toBe(true);
  });

  it('labels the trigger from valueLabel when the picked option is not in this search', async () => {
    const page = await renderPage(<Picker options={[]} value="p9" valueLabel="Nadia Fares" />);

    expect(byRole(page.root, 'combobox', 'Patient')?.textContent).toBe('Nadia Fares');
  });
});

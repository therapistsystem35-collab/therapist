// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { describe, expect, it } from 'vitest';
import { Combobox } from '@/components/common/Combobox';
import { DatePicker } from '@/components/common/DatePicker';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { AdminKitProvider } from '@/lib/kit/adminKit';
import { renderPage } from '@/test/renderPage';

/*
 * On the admin panel every field reads as one design: a date picker and a combobox (built on the outline button) are drawn like the
 * text input, and a select takes the input's type size. Outside the admin kit (Physio, Patient) nothing changes.
 */
const OPTIONS = [{ id: 'a', name: 'Alpha' }];

function fields() {
  return (
    <>
      <Input aria-label="Name" />
      <Select aria-label="Status"><option value="">All</option></Select>
      <DatePicker aria-label="Date" />
      <Combobox aria-label="Pick" placeholder="Pick one" searchPlaceholder="Search" options={OPTIONS} getKey={(option) => option.id} value="" onChange={() => {}} renderValue={(option) => option.name} renderOption={(option) => option.name} />
    </>
  );
}

async function classes(tree: ReactNode) {
  const page = await renderPage(tree, { panel: null });
  const of = (selector: string) => (page.root.querySelector(selector)?.className ?? '').split(/\s+/);
  const result = {
    input: of('input[aria-label="Name"]'),
    select: of('select[aria-label="Status"]'),
    date: of('button[aria-label="Date"]'),
    combo: of('button[aria-label="Pick"]'),
  };
  page.unmount();
  return result;
}

describe('admin field looks', () => {
  it('draws the date picker and combobox triggers like the text input on the admin panel', async () => {
    const { input, date, combo } = await classes(<AdminKitProvider>{fields()}</AdminKitProvider>);

    for (const trigger of [date, combo]) {
      for (const token of ['border-input', 'bg-transparent', 'text-base', 'md:text-sm', 'shadow-xs', 'rounded-md']) {
        expect(input).toContain(token);
        expect(trigger).toContain(token);
      }
      expect(trigger).not.toContain('bg-background');
      expect(trigger).not.toContain('hover:bg-accent');
    }
  });

  it('gives the select the text input type size on the admin panel', async () => {
    const { select } = await classes(<AdminKitProvider>{fields()}</AdminKitProvider>);
    expect(select).toContain('text-base');
    expect(select).toContain('md:text-sm');
    expect(select).not.toContain('text-sm');
  });

  it('leaves the other portals as they were', async () => {
    const { select, date, combo } = await classes(fields());
    expect(date).toContain('bg-background');
    expect(combo).toContain('hover:bg-accent');
    expect(select).toContain('text-sm');
  });
});

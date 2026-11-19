// @vitest-environment jsdom
import { act, useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { allByRole, byRole, flush, hasText, key, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TabLinks, Tabs } from './Tabs';

const tabs = [
  { id: 'overview', label: 'Overview' },
  { id: 'notes', label: 'Notes', hint: 3 },
  { id: 'files', label: 'Files', hint: '' },
];

function CaseTabs({ onChange }: { onChange: (id: string) => void }) {
  const [value, setValue] = useState('overview');
  return (
    <Tabs
      tabs={tabs}
      value={value}
      label="Case sections"
      onChange={(id) => {
        setValue(id);
        onChange(id);
      }}
    >
      <p>Panel: {value}</p>
    </Tabs>
  );
}

describe('Tabs', () => {
  it('switches the panel and shows a count hint only when there is one', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<CaseTabs onChange={onChange} />);

    expect(byRole(page.root, 'tablist', 'Case sections')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Notes3')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Files')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Overview')?.getAttribute('aria-selected')).toBe('true');

    await press(byRole(page.root, 'tab', 'Notes3'));
    expect(onChange).toHaveBeenCalledWith('notes');
    expect(byRole(page.root, 'tabpanel')?.textContent).toBe('Panel: notes');
  });

  it('renders no panel for a filter-only tab row', async () => {
    const page = await renderPage(<Tabs tabs={tabs} value="overview" onChange={() => undefined} />);

    expect(byRole(page.root, 'tablist', 'Sections')).not.toBeNull();
    expect(byRole(page.root, 'tabpanel')).toBeNull();
  });

  it('places actions on the tab row', async () => {
    const page = await renderPage(
      <Tabs tabs={tabs} value="overview" onChange={() => undefined} actions={<button type="button">Add session</button>} />,
    );

    expect(byRole(page.root, 'button', 'Add session')).not.toBeNull();
    expect(byRole(page.root, 'tablist', 'Sections')).not.toBeNull();
  });
});

const recordTabs = [
  { id: 'chronic', label: 'Chronic Conditions' },
  { id: 'allergy', label: 'Allergies' },
  { id: 'rehab', label: 'Rehabilitation' },
];

function RecordTabs({ onChange }: { onChange: (id: string) => void }) {
  const [value, setValue] = useState('chronic');
  return (
    <Tabs
      appearance="record"
      tabs={recordTabs}
      value={value}
      label="Medical history sections"
      onChange={(id) => {
        setValue(id);
        onChange(id);
      }}
    >
      <p>Panel: {value}</p>
    </Tabs>
  );
}

function selected(root: ParentNode): string | undefined {
  return allByRole(root, 'tab').find((tab) => tab.getAttribute('aria-selected') === 'true')?.textContent ?? undefined;
}

async function arrow(root: ParentNode, name: string): Promise<void> {
  const current = allByRole(root, 'tab').find((tab) => tab.getAttribute('aria-selected') === 'true');
  await act(async () => {
    current?.focus();
  });
  await key(current, name);
  await flush();
}

describe('Tabs appearance="record"', () => {
  it('keeps the tab semantics: one tablist, the selected tab controls the labelled panel', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<RecordTabs onChange={onChange} />);

    const list = byRole(page.root, 'tablist', 'Medical history sections');
    expect(list).not.toBeNull();
    expect(allByRole(list!, 'tab').map((tab) => tab.textContent)).toEqual(['Chronic Conditions', 'Allergies', 'Rehabilitation']);
    expect(selected(page.root)).toBe('Chronic Conditions');

    const active = byRole(page.root, 'tab', 'Chronic Conditions')!;
    const panel = byRole(page.root, 'tabpanel')!;
    expect(active.getAttribute('aria-controls')).toBe(panel.id);
    expect(panel.getAttribute('aria-labelledby')).toBe(active.id);
    expect(byRole(page.root, 'tab', 'Allergies')?.getAttribute('aria-selected')).toBe('false');

    await press(byRole(page.root, 'tab', 'Rehabilitation'));
    expect(onChange).toHaveBeenCalledWith('rehab');
    expect(selected(page.root)).toBe('Rehabilitation');
    expect(byRole(page.root, 'tabpanel')?.textContent).toBe('Panel: rehab');
  });

  it('moves with the arrow keys, Home and End, wrapping at the ends', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<RecordTabs onChange={onChange} />);

    await arrow(page.root, 'ArrowRight');
    expect(selected(page.root)).toBe('Allergies');
    await arrow(page.root, 'End');
    expect(selected(page.root)).toBe('Rehabilitation');
    await arrow(page.root, 'ArrowRight');
    expect(selected(page.root)).toBe('Chronic Conditions');
    await arrow(page.root, 'ArrowLeft');
    expect(selected(page.root)).toBe('Rehabilitation');
    await arrow(page.root, 'Home');
    expect(selected(page.root)).toBe('Chronic Conditions');
    expect(onChange.mock.calls.map(([id]) => id)).toEqual(['allergy', 'rehab', 'chronic', 'rehab', 'chronic']);
    expect(byRole(page.root, 'tabpanel')?.textContent).toBe('Panel: chronic');
  });

  it('follows the reading direction in Arabic: ArrowLeft is next, ArrowRight is previous', async () => {
    const page = await renderPage(<RecordTabs onChange={() => undefined} />, { locale: 'ar' });

    expect(byRole(page.root, 'tablist', 'Medical history sections')?.closest('[dir]')?.getAttribute('dir')).toBe('rtl');
    await arrow(page.root, 'ArrowLeft');
    expect(selected(page.root)).toBe('Allergies');
    await arrow(page.root, 'ArrowLeft');
    expect(selected(page.root)).toBe('Rehabilitation');
    await arrow(page.root, 'ArrowRight');
    expect(selected(page.root)).toBe('Allergies');
  });

  it('is opt-in: the default row keeps its segmented look and left-to-right keys', async () => {
    const page = await renderPage(<Tabs tabs={tabs} value="overview" onChange={() => undefined} label="Case sections" />, { locale: 'ar' });

    const list = byRole(page.root, 'tablist', 'Case sections')!;
    expect(list.closest('[data-appearance="record"]')).toBeNull();
    expect(list.className).toContain('bg-muted');
    expect(list.closest('[dir]')?.getAttribute('dir')).toBe('ltr');

    const record = await renderPage(<Tabs appearance="record" tabs={tabs} value="overview" onChange={() => undefined} label="Record sections" />);
    const recordList = byRole(record.root, 'tablist', 'Record sections')!;
    expect(recordList.closest('[data-appearance="record"]')).not.toBeNull();
    expect(recordList.className).not.toContain('bg-muted');
    expect(byRole(record.root, 'tab', 'Notes3')).not.toBeNull();
    expect(recordList.hasAttribute('data-record-tabs')).toBe(true);
    const recordTab = recordList.querySelector<HTMLElement>('[role="tab"]')!;
    expect(recordTab.hasAttribute('data-record-tab')).toBe(true);
    expect(recordTab.className).toContain('text-record-tab-foreground');
    expect(recordTab.className).toContain('focus-visible:ring-0');
    expect(byRole(record.root, 'tabpanel')).toBeNull();
  });
});

describe('TabLinks', () => {
  it('marks the current section and routes to another', async () => {
    const links = [
      { id: 'profile', label: 'Profile', to: '/physio-dashboard/patients/abc' },
      { id: 'cases', label: 'Cases', to: '/physio-dashboard/patients/abc/cases' },
    ];
    const page = await renderPage(<TabLinks tabs={links} current="profile" label="Patient sections" />, { path: '/physio-dashboard/patients/abc' });

    expect(byRole(page.root, 'navigation', 'Patient sections')).not.toBeNull();
    expect(byRole(page.root, 'link', 'Profile')?.getAttribute('aria-current')).toBe('page');
    expect(byRole(page.root, 'link', 'Cases')?.hasAttribute('aria-current')).toBe(false);

    await press(byRole(page.root, 'link', 'Cases'));
    expect(page.location().pathname).toBe('/physio-dashboard/patients/abc/cases');
    expect(hasText(page.root, 'Profile')).toBe(false);
  });
});

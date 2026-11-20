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

const caseTabs = [
  { id: 'overview', label: 'Overview' },
  { id: 'sessions', label: 'Sessions', hint: 7 },
  { id: 'assessments', label: 'Assessments', hint: '1/3' },
  { id: 'files', label: 'Files', hint: undefined },
];

function UnderlineTabs({ onChange, sticky = false }: { onChange: (id: string) => void; sticky?: boolean }) {
  const [value, setValue] = useState('overview');
  return (
    <Tabs
      appearance="underline"
      sticky={sticky}
      tabs={caseTabs}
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

describe('Tabs appearance="underline"', () => {
  it('is a real tab list: names with a spaced count, one selected tab, one panel', async () => {
    const page = await renderPage(<UnderlineTabs onChange={() => undefined} />);

    const list = byRole(page.root, 'tablist', 'Case sections')!;
    expect(list).not.toBeNull();
    expect(list.closest('[data-appearance="underline"]')).not.toBeNull();
    expect(allByRole(list, 'tab').map((tab) => tab.textContent)).toEqual(['Overview', 'Sessions 7', 'Assessments 1/3', 'Files']);
    expect(byRole(page.root, 'tab', 'Sessions 7')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Files')).not.toBeNull();
    expect(selected(page.root)).toBe('Overview');
    expect(byRole(page.root, 'tab', 'Sessions 7')?.getAttribute('aria-selected')).toBe('false');

    const panels = allByRole(page.root, 'tabpanel');
    expect(panels).toHaveLength(1);
    expect(panels[0].textContent).toBe('Panel: overview');
    expect(panels[0].getAttribute('aria-labelledby')).toBe(byRole(page.root, 'tab', 'Overview')?.id);
  });

  it('calls onChange on a click and on an arrow key, and renders only the new panel', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<UnderlineTabs onChange={onChange} />);

    await press(byRole(page.root, 'tab', 'Assessments 1/3'));
    expect(onChange).toHaveBeenLastCalledWith('assessments');
    expect(selected(page.root)).toBe('Assessments 1/3');

    await arrow(page.root, 'ArrowRight');
    expect(onChange).toHaveBeenLastCalledWith('files');
    expect(allByRole(page.root, 'tabpanel').map((panel) => panel.textContent)).toEqual(['Panel: files']);
  });

  it('follows the reading direction in Arabic', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<UnderlineTabs onChange={onChange} />, { locale: 'ar' });

    expect(byRole(page.root, 'tablist', 'Case sections')?.closest('[dir]')?.getAttribute('dir')).toBe('rtl');
    await arrow(page.root, 'ArrowLeft');
    expect(onChange).toHaveBeenLastCalledWith('sessions');
    await arrow(page.root, 'ArrowRight');
    expect(onChange).toHaveBeenLastCalledWith('overview');
  });

  it('reports one change per mouse press, though Radix activates the tab on its focus and on the press', async () => {
    const onChange = vi.fn();
    const page = await renderPage(<UnderlineTabs onChange={onChange} />);

    await press(byRole(page.root, 'tab', 'Files'));
    expect(onChange).toHaveBeenCalledTimes(1);
    await press(byRole(page.root, 'tab', 'Overview'));
    await press(byRole(page.root, 'tab', 'Files'));
    expect(onChange.mock.calls.map(([id]) => id)).toEqual(['files', 'overview', 'files']);
  });

  it('marks the tabs as pointer-driven after a mouse press and keyboard-driven after a key, for the focus outline', async () => {
    const page = await renderPage(<UnderlineTabs onChange={() => undefined} />);
    const root = byRole(page.root, 'tablist', 'Case sections')!.closest('[data-appearance="underline"]')!;

    expect(root.hasAttribute('data-pointer')).toBe(false);
    await press(byRole(page.root, 'tab', 'Files'));
    expect(root.hasAttribute('data-pointer')).toBe(true);
    await arrow(page.root, 'ArrowLeft');
    expect(root.hasAttribute('data-pointer')).toBe(false);
  });

  it('sticks under the page header only when asked', async () => {
    const plain = await renderPage(<UnderlineTabs onChange={() => undefined} />);
    expect(byRole(plain.root, 'tablist', 'Case sections')?.closest('[data-sticky]')).toBeNull();
    plain.unmount();

    const sticky = await renderPage(<UnderlineTabs onChange={() => undefined} sticky />);
    const bar = byRole(sticky.root, 'tablist', 'Case sections')?.closest('[data-sticky]');
    expect(bar).not.toBeNull();
    expect(bar?.className).toContain('top-[var(--sticky-header-h,0px)]');
  });

  it('shows a keyboard focus outline on the triggers and on the focusable panel', async () => {
    const page = await renderPage(<UnderlineTabs onChange={() => undefined} />);
    const trigger = byRole(page.root, 'tab', 'Overview')!;
    const panel = allByRole(page.root, 'tabpanel')[0];

    // `focus:outline-none` would zero Tailwind's outline style and hide the focus-visible outline.
    expect(trigger.className).not.toContain('focus:outline-none');
    expect(trigger.className).toContain('focus-visible:outline-2');
    // ... and none after a mouse press (the root is then marked data-pointer).
    expect(trigger.className).toContain('group-data-[pointer]/tabs:focus-visible:outline-none');
    expect(panel.getAttribute('tabindex')).toBe('0');
    expect(panel.className).toContain('focus-visible:outline-solid');
    expect(panel.className).toContain('focus-visible:outline-2');
    expect(panel.className).toContain('focus-visible:outline-primary');
  });

  it('scrolls its own list, not the page, to show the newly active tab', async () => {
    const page = await renderPage(<UnderlineTabs onChange={() => undefined} />);
    const list = byRole(page.root, 'tablist', 'Case sections')!;
    let scrollLeft = 0;
    Object.defineProperty(list, 'scrollWidth', { configurable: true, value: 600 });
    Object.defineProperty(list, 'clientWidth', { configurable: true, value: 300 });
    Object.defineProperty(list, 'scrollLeft', { configurable: true, get: () => scrollLeft, set: (next: number) => {
        scrollLeft = next;
      },
    });
    list.getBoundingClientRect = () => ({ left: 0, right: 300 }) as DOMRect;
    const files = byRole(page.root, 'tab', 'Files')!;
    files.getBoundingClientRect = () => ({ left: 400, right: 480 }) as DOMRect;
    const scrollIntoView = vi.fn();
    files.scrollIntoView = scrollIntoView;

    await press(files);
    expect(scrollLeft).toBe(196);
    expect(scrollIntoView).not.toHaveBeenCalled();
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

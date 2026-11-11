// @vitest-environment jsdom
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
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
